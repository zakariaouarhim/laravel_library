<?php

namespace App\Services\Seo;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\PublishingHouse;
use App\Models\Series;
use App\Services\APIService;
use App\Support\DescriptionText;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Builds schema.org JSON-LD payloads (as plain associative arrays).
 *
 * Consumers pass the result to the <x-seo.json-ld> Blade component, which
 * json_encode()s + emits the <script type="application/ld+json"> tag.
 *
 * Null fields are stripped before emission via stripNulls() — Google ignores
 * them but the Rich Results Test flags empty fields as warnings.
 */
class SchemaBuilder
{
    /** The fragment that ends each type's @id (see entityId()). */
    private const ID_FRAGMENTS = [
        'Person'       => 'person',
        'Organization' => 'organization',
        'BookSeries'   => 'series',
    ];

    public function forBook(Book $book): array
    {
        $approvedReviews = $book->relationLoaded('reviewsWithUsers')
            ? $book->reviewsWithUsers->where('status', 'approved')
            : collect();
        $ratingCount = $approvedReviews->count();
        $avgRating   = $approvedReviews->avg('rating') ?? 0;

        // Embed Review objects inside Product (Google attaches them to the Product
        // entity, unlocking review snippets in SERP). Cap at 10 to avoid bloat.
        $reviewObjects = $approvedReviews
            ->sortByDesc('created_at')
            ->take(10)
            ->values()
            ->map(fn ($r) => $this->stripNulls([
                '@type'         => 'Review',
                'reviewRating'  => [
                    '@type'       => 'Rating',
                    'ratingValue' => (int) $r->rating,
                    'bestRating'  => 5,
                    'worstRating' => 1,
                ],
                'author'        => ['@type' => 'Person', 'name' => $r->user?->name ?: 'قارئ'],
                'reviewBody'    => $r->comment ? Str::limit(strip_tags($r->comment), 500) : null,
                'datePublished' => $r->created_at?->toIso8601String(),
            ]))
            ->all();

        // The records themselves, not the author_name / publishing_house_name
        // accessors: those return "Unknown Author" / "Unknown Publisher" when
        // there is no record, which is not a name to give Google.
        $publisher     = $book->publishingHouse;
        $publisherPage = $publisher?->publicPage();
        $currency      = 'MAD';

        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => ['Book', 'Product'],
            'name'     => $book->title,
            'url'      => route('moredetail2.page', $book),
            'image'    => $book->image ? asset($book->image) : asset(config('seo.default_image')),
            // Plain text: the rewrite job left Markdown in some descriptions.
            'description' => DescriptionText::plain($book->description) ?: null,
            'isbn'        => $book->isbn ?: null,
            // schema.org wants a language code ("ar"), not our internal "arabic".
            'inLanguage'  => APIService::isoLanguageCode($book->language),
            'numberOfPages' => $book->page_num ? (int) $book->page_num : null,
            // Author, publisher and series carry the url and @id of the pages
            // this one links to, so Google ties the book to those pages.
            'author'    => $this->authorRef($book->primaryAuthor),
            'publisher' => $this->entityRef(
                'Organization',
                $publisher?->name,
                $publisherPage ? route('publisher.show', $publisherPage) : null
            ),
            // Only a volume is part of the series: a bundle is the whole set,
            // and the series page lists volumes only (Series::books()).
            'isPartOf'  => $book->series && !$book->isBundle()
                ? $this->entityRef('BookSeries', $book->series->name, route('series.show', $book->series))
                : null,
            'brand'     => $publisher ? ['@type' => 'Brand', 'name' => $publisher->name] : null,
            'offers' => [
                '@type'                  => 'Offer',
                'price'                  => $book->price,
                'priceCurrency'          => $currency,
                'availability'           => ($book->quantity ?? 0) > 0
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'url'                    => route('moredetail2.page', $book),
                'shippingDetails'        => $this->buildShippingDetails($currency),
                'hasMerchantReturnPolicy' => $this->buildReturnPolicy(),
            ],
            'aggregateRating' => $ratingCount > 0 ? [
                '@type'       => 'AggregateRating',
                'ratingValue' => round($avgRating, 1),
                'reviewCount' => $ratingCount,
                'bestRating'  => 5,
                'worstRating' => 1,
            ] : null,
            'review' => !empty($reviewObjects) ? $reviewObjects : null,
        ];

        // An accessory (reading lamp, bookmark) shares the book page but is a
        // plain Product: typing it Book, with a language or an author, would
        // describe it as something it is not.
        if ($book->type === 'accessory') {
            $schema['@type'] = 'Product';
            $schema = Arr::except($schema, ['isbn', 'inLanguage', 'numberOfPages', 'author', 'publisher', 'isPartOf']);
        }

        return $this->stripNulls($schema);
    }

    public function forAuthor(Author $author): array
    {
        $url = route('author.show', $author);

        return $this->stripNulls([
            '@context'    => 'https://schema.org',
            '@type'       => 'Person',
            '@id'         => $this->entityId('Person', $url),
            'name'        => $author->name,
            'url'         => $url,
            'image'       => $author->profile_image
                ? asset('storage/' . $author->profile_image)
                : null,
            'description' => $author->meta_description
                ?: ($author->biography ? Str::limit(strip_tags($author->biography), 300) : null),
            'nationality' => $author->nationality ?: null,
            'birthDate'   => $author->birth_date?->toDateString(),
            'deathDate'   => $author->death_date?->toDateString(),
            // Wikipedia sameAs only when api_source explicitly = 'wikipedia'.
            'sameAs'      => ($author->api_source === 'wikipedia' && $author->api_id)
                ? ["https://en.wikipedia.org/wiki/{$author->api_id}"]
                : null,
        ]);
    }

    public function forPublisher(PublishingHouse $publisher): array
    {
        $address = $publisher->address
            ? $this->stripNulls([
                '@type'          => 'PostalAddress',
                'streetAddress'  => $publisher->address,
                'addressCountry' => $publisher->country ?: null,
            ])
            : null;

        $url = route('publisher.show', $publisher);

        return $this->stripNulls([
            '@context'    => 'https://schema.org',
            '@type'       => 'Organization',
            '@id'         => $this->entityId('Organization', $url),
            'name'        => $publisher->name,
            'url'         => $url,
            'logo'        => $publisher->logo ? asset($publisher->logo) : null,
            'foundingDate' => $publisher->founded_year ? (string) $publisher->founded_year : null,
            'address'     => $address,
            'email'       => $publisher->email ?: null,
            'telephone'   => $publisher->phone ?: null,
            'description' => $publisher->meta_description
                ?: ($publisher->description ? Str::limit(strip_tags($publisher->description), 300) : null),
        ]);
    }

    /**
     * CollectionPage with embedded ItemList. $books may be paginator or collection.
     *
     * @param string|null $url   the page's canonical (page 2 onwards has its own)
     * @param string[]    $intro the intro paragraphs this page shows (page 1
     *                           only); the first describes the collection
     */
    public function forCategory(Category $category, $books, ?string $url = null, array $intro = []): array
    {
        return $this->stripNulls([
            '@context'    => 'https://schema.org',
            '@type'       => 'CollectionPage',
            // An English or French category goes by its own name, as on the
            // page ("Romance", not "كتب Romance").
            'name'        => $category->meta_title
                ?: ($category->languageTree() ? $category->name : "كتب {$category->name}"),
            'description' => $category->meta_description
                ?: ($intro ? Str::limit($intro[0], 300) : null),
            'url'         => $url ?? route('by-category', $category),
            'mainEntity'  => $this->forItemList($books),
        ]);
    }

    /**
     * BookSeries with hasPart = ItemList of volumes.
     */
    public function forSeries(Series $series, $books): array
    {
        $url = route('series.show', $series);

        return $this->stripNulls([
            '@context'      => 'https://schema.org',
            '@type'         => 'BookSeries',
            '@id'           => $this->entityId('BookSeries', $url),
            'name'          => $series->name,
            'url'           => $url,
            'image'         => $series->cover_image ? asset('storage/' . $series->cover_image) : null,
            'author'        => $this->authorRef($series->author),
            'numberOfItems' => $series->total_volumes ?: null,
            'description'   => $series->description
                ? Str::limit(strip_tags($series->description), 300)
                : null,
            'hasPart'       => $books && $books->count() > 0 ? $this->forItemList($books) : null,
        ]);
    }

    /**
     * FAQPage with N Question/Answer pairs. Pass a Collection of Faq models.
     * Returns [] when collection is empty (caller gates emission).
     */
    public function forFaqPage($faqs): array
    {
        $items = $faqs instanceof Collection ? $faqs : collect($faqs);
        if ($items->isEmpty()) {
            return [];
        }

        return [
            '@context'   => 'https://schema.org',
            '@type'      => 'FAQPage',
            'mainEntity' => $items->values()->map(fn ($f) => [
                '@type'          => 'Question',
                'name'           => $f->question,
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text'  => strip_tags($f->answer),
                ],
            ])->all(),
        ];
    }

    /**
     * Plain ItemList of books — each entry links to the book detail page.
     * Accepts Collection or LengthAwarePaginator (the latter exposes ->items()).
     *
     * When $name is provided, the result includes @context + name and is suitable
     * for standalone emission as its own <script type="application/ld+json"> block.
     */
    public function forItemList($books, int $startPosition = 1, ?string $name = null): array
    {
        $items = $books instanceof Collection ? $books : collect($books->items() ?? $books);

        $schema = [];
        if ($name !== null) {
            $schema['@context'] = 'https://schema.org';
        }
        $schema['@type']           = 'ItemList';
        if ($name !== null) {
            $schema['name'] = $name;
        }
        $schema['numberOfItems']   = $items->count();
        $schema['itemListElement'] = $items->values()->map(fn ($book, $i) => [
            '@type'    => 'ListItem',
            'position' => $startPosition + $i,
            'url'      => route('moredetail2.page', $book),
            'name'     => $book->title,
        ])->all();

        return $schema;
    }

    /**
     * BreadcrumbList from a trail of ['label' => 'X', 'url' => '...'] items.
     * The last item typically omits url (it's the current page).
     */
    public function forBreadcrumbs(array $trail): array
    {
        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => collect($trail)->values()->map(fn ($crumb, $i) => $this->stripNulls([
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => $crumb['label'],
                'item'     => $crumb['url'] ?? null,
            ]))->all(),
        ];
    }

    /**
     * WebSite + SearchAction (sitelinks search box). Emitted on homepage only.
     */
    public function forWebsite(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type'    => 'WebSite',
            'name'     => config('seo.site_name'),
            'url'      => url('/'),
            'potentialAction' => [
                '@type'  => 'SearchAction',
                'target' => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => url('/search-results') . '?query={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * BookStore (specialized LocalBusiness) — emitted on homepage + contact page
     * when admin has populated a complete address in SystemSetting. Returns []
     * if addressLocality (city) is missing — empty/partial address worse than no
     * schema (Google demotes for incomplete LocalBusiness data).
     */
    public function forBookStore(): array
    {
        $get = fn ($k, $d = null) => \App\Models\SystemSetting::getSetting($k, $d);

        $city = trim((string) $get('store_city', ''));
        if ($city === '') {
            return [];
        }

        $lat = $get('store_latitude');
        $lng = $get('store_longitude');

        return $this->stripNulls([
            '@context'    => 'https://schema.org',
            '@type'       => 'BookStore',
            'name'        => config('seo.organization.name'),
            'url'         => url('/'),
            'image'       => asset(config('seo.organization.logo')),
            'telephone'   => $get('store_phone') ?: null,
            'email'       => $get('store_email') ?: null,
            'address'     => [
                '@type'           => 'PostalAddress',
                'streetAddress'   => $get('store_street') ?: null,
                'addressLocality' => $city,
                'addressRegion'   => $get('store_region') ?: null,
                'postalCode'      => $get('store_postal_code') ?: null,
                'addressCountry'  => $get('store_country', 'MA') ?: 'MA',
            ],
            'geo'         => ($lat !== '' && $lng !== '' && $lat !== null && $lng !== null) ? [
                '@type'     => 'GeoCoordinates',
                'latitude'  => (string) $lat,
                'longitude' => (string) $lng,
            ] : null,
            'openingHours' => $get('opening_hours') ?: null,
            'sameAs'       => !empty(config('seo.organization.social'))
                ? array_values(config('seo.organization.social'))
                : null,
        ]);
    }

    /**
     * Sitewide Organization (emitted from layouts/public.blade.php on every page).
     */
    public function forOrganization(): array
    {
        return $this->stripNulls([
            '@context' => 'https://schema.org',
            '@type'    => 'Organization',
            'name'     => config('seo.organization.name'),
            'url'      => url('/'),
            'logo'     => asset(config('seo.organization.logo')),
            'sameAs'   => !empty(config('seo.organization.social'))
                ? array_values(config('seo.organization.social'))
                : null,
        ]);
    }

    /**
     * OfferShippingDetails read from SystemSetting. Rate reuses shipping_cost;
     * country reuses store_country (defaults MA). Caller passes currency so
     * shipping matches offer currency.
     */
    private function buildShippingDetails(string $currency): array
    {
        $get = fn ($k, $d = null) => \App\Models\SystemSetting::getSetting($k, $d);

        return [
            '@type'        => 'OfferShippingDetails',
            'shippingRate' => [
                '@type'    => 'MonetaryAmount',
                'value'    => (string) $get('shipping_cost', '25'),
                'currency' => $currency,
            ],
            'shippingDestination' => [
                '@type'          => 'DefinedRegion',
                'addressCountry' => $get('store_country', 'MA') ?: 'MA',
            ],
            'deliveryTime' => [
                '@type'        => 'ShippingDeliveryTime',
                'handlingTime' => [
                    '@type'    => 'QuantitativeValue',
                    'minValue' => (int) $get('shipping_handling_days_min', 0),
                    'maxValue' => (int) $get('shipping_handling_days_max', 1),
                    'unitCode' => 'DAY',
                ],
                'transitTime' => [
                    '@type'    => 'QuantitativeValue',
                    'minValue' => (int) $get('shipping_transit_days_min', 2),
                    'maxValue' => (int) $get('shipping_transit_days_max', 5),
                    'unitCode' => 'DAY',
                ],
            ],
        ];
    }

    /**
     * MerchantReturnPolicy from SystemSetting. Defaults: 7-day window, return
     * by mail, customer pays return shipping (matches typical Moroccan retail).
     * returnMethod / returnFees are short identifiers stored in settings and
     * expanded to full schema.org URLs here.
     */
    private function buildReturnPolicy(): array
    {
        $get = fn ($k, $d = null) => \App\Models\SystemSetting::getSetting($k, $d);

        return [
            '@type'                => 'MerchantReturnPolicy',
            'applicableCountry'    => $get('store_country', 'MA') ?: 'MA',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays'   => (int) $get('return_window_days', 7),
            'returnMethod'         => 'https://schema.org/' . $get('return_method', 'ReturnByMail'),
            'returnFees'           => 'https://schema.org/' . $get('return_fees', 'ReturnFeesCustomerResponsibility'),
        ];
    }

    /**
     * The @id of an author, publisher or series: its page URL plus a fragment
     * naming the type. Its own page and every page that mentions it use the
     * same @id, so Google reads them as one person, publisher or series.
     */
    private function entityId(string $type, string $url): string
    {
        return $url . '#' . self::ID_FRAGMENTS[$type];
    }

    /**
     * A mention of an author, publisher or series: its name, plus its page's
     * url and @id when it has a page. Null when there is no name.
     */
    private function entityRef(string $type, ?string $name, ?string $url): ?array
    {
        if (!$name) {
            return null;
        }

        return $this->stripNulls([
            '@type' => $type,
            '@id'   => $url ? $this->entityId($type, $url) : null,
            'name'  => $name,
            'url'   => $url,
        ]);
    }

    /**
     * An author as credited (the name the page shows), linked to the page
     * the visible link lands on: the root author's page for a merged
     * duplicate, none when that link would 404.
     */
    private function authorRef(?Author $author): ?array
    {
        $page = $author?->publicPage();

        return $this->entityRef('Person', $author?->name, $page ? route('author.show', $page) : null);
    }

    /**
     * Recursively drop null values and empty arrays so the rendered JSON-LD
     * carries only meaningful fields. Required-by-schema fields should be
     * validated upstream by the caller; this is purely cosmetic cleanup.
     */
    private function stripNulls(array $schema): array
    {
        return collect($schema)
            ->map(fn ($v) => is_array($v) ? $this->stripNulls($v) : $v)
            ->reject(fn ($v) => $v === null || $v === '' || (is_array($v) && empty($v)))
            ->all();
    }
}
