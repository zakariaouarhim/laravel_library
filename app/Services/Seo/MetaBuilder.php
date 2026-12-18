<?php

namespace App\Services\Seo;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\PublishingHouse;
use App\Models\Series;
use App\Support\ArabicCount;
use App\Support\DescriptionText;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Builds the per-page SEO payload (title, description, canonical, OG image, type, robots)
 * consumed by `<x-seo.head>` in the public layout. Always prefers admin-edited
 * meta_title / meta_description columns over generated fallbacks.
 *
 * Generated text says only what the page shows: hub descriptions name the
 * page's own book count and first books, which also keeps them unique.
 */
class MetaBuilder
{
    /** At most this many book titles in a hub description. */
    private const LISTED_TITLES = 3;

    /** Root names of the foreign-language category trees (ids differ between environments). */
    private const ENGLISH_ROOT = 'english books';
    private const FRENCH_ROOT  = 'french';

    /** First words of Arabic category names that already say what they hold: no "كتب" in front. */
    private const SELF_DESCRIBING = [
        'كتب', 'الكتب', 'روايات', 'الروايات', 'رواية', 'أدب', 'الأدب', 'قصص', 'القصص',
        'مذكرات', 'سيرة', 'السيرة', 'مقالات', 'سلسلة',
    ];

    public function forHomepage(): array
    {
        return [
            'title'       => config('seo.default_title'),
            'description' => config('seo.default_description'),
            // Canonical to root, not /index — same controller serves both, prefer the shorter URL.
            'canonical'   => url('/'),
            'image'       => $this->defaultImage(),
            'type'        => 'website',
        ];
    }

    public function forBook(Book $book): array
    {
        $title      = $this->clean($book->title);
        $authorName = $this->clean($book->primaryAuthor?->name) ?: null;

        $text        = DescriptionText::plain($book->description);
        $description = $book->meta_description
            ?: $this->clip($text !== '' ? $text : $this->bookFallbackDescription($title, $authorName));

        return [
            'title'       => $book->meta_title ?: $this->bookTitle($title, $authorName, $this->editionLabel($book)),
            'description' => $description,
            'canonical'   => route('moredetail2.page', $book),
            'image'       => $book->image ? asset($book->image) : $this->defaultImage(),
            'type'        => 'product',
        ];
    }

    /**
     * @param int        $bookCount the count the page shows for this author
     * @param Collection $books     the books the page lists first
     */
    public function forAuthor(Author $author, int $bookCount = 0, ?Collection $books = null): array
    {
        $name  = $this->clean($author->name);
        $title = $author->meta_title ?: $this->withSiteName("كتب {$name}");
        $bio   = trim(strip_tags($author->biography ?? ''));
        $description = $author->meta_description
            ?: ($bio !== '' ? $this->clip($bio) : $this->arabicListing("كتب {$name}", $bookCount, $books ?? collect()));

        return [
            'title'       => $title,
            'description' => $description,
            'canonical'   => route('author.show', $author),
            'image'       => $author->profile_image
                ? asset('storage/' . $author->profile_image)
                : $this->defaultImage(),
            'type'        => 'profile',
        ];
    }

    /**
     * Page 2 onwards is a page of its own (its own books, its own canonical),
     * so its title carries the page number: "روايات في المغرب - صفحة 2 - مكتبة الفقراء".
     *
     * @param int|null        $bookCount the count of books the page lists
     * @param Collection|null $books     the books the page lists first
     * @param int             $page      the listing page shown
     */
    public function forCategory(Category $category, ?int $bookCount = null, ?Collection $books = null, int $page = 1): array
    {
        $name  = $this->clean($category->name);
        $count = $bookCount ?? 0;
        $books ??= collect();
        [$tree, $isRoot] = $this->languageTree($category);
        $pageLabel = $page > 1 ? ' - ' . ($tree === null ? 'صفحة' : 'Page') . " {$page}" : '';

        $title = $category->meta_title
            ? $category->meta_title . $pageLabel
            : $this->categoryTitle($name, $tree, $isRoot, $pageLabel);
        // The admin's meta description, or the generated one. The intro text
        // (editorial_content) is left out: the generated line (count, price,
        // delivery, titles) says more in a search result than the intro's
        // first 155 characters cut mid-sentence.
        $description = $category->meta_description
            ?: $this->categoryDescription($name, $tree, $isRoot, $count, $books);

        return [
            'title'       => $title,
            'description' => $description,
            // Only ?page: the view switch and tracking parameters stay out.
            'canonical'   => route('by-category', $page > 1 ? [$category, 'page' => $page] : $category),
            'image'       => $this->defaultImage(),
            'type'        => 'website',
        ];
    }

    /**
     * @param int        $bookCount the count of books the page lists
     * @param Collection $books     the books the page lists first
     */
    public function forPublisher(PublishingHouse $publisher, int $bookCount = 0, ?Collection $books = null): array
    {
        $name  = $this->clean($publisher->name);
        $title = $publisher->meta_title ?: $this->withSiteName("إصدارات {$name}");
        $about = trim(strip_tags($publisher->description ?? ''));
        $description = $publisher->meta_description
            ?: ($about !== '' ? $this->clip($about) : $this->arabicListing("إصدارات {$name}", $bookCount, $books ?? collect()));

        return [
            'title'       => $title,
            'description' => $description,
            'canonical'   => route('publisher.show', $publisher),
            'image'       => $publisher->logo ? asset($publisher->logo) : $this->defaultImage(),
            'type'        => 'website',
        ];
    }

    public function forSeries(Series $series): array
    {
        $name        = $this->clean($series->name);
        // Some series are named "سلسلة أرض زيكولا" already.
        $label       = Str::startsWith($name, 'سلسلة') ? $name : "سلسلة {$name}";
        $title       = $this->withSiteName($label);
        $about       = DescriptionText::plain($series->description);
        $description = $this->clip($about !== '' ? $about : "تصفح كتب {$label} المتوفرة في " . config('seo.site_name') . '.');

        return [
            'title'       => $title,
            'description' => $description,
            'canonical'   => route('series.show', $series),
            'image'       => $this->defaultImage(),
            'type'        => 'website',
        ];
    }

    /**
     * Search results — always noindex,follow.
     */
    public function forSearch(?string $query = null): array
    {
        $title = $query
            ? $this->clipTitle("نتائج البحث عن \"{$query}\" - مكتبة الفقراء")
            : 'البحث - مكتبة الفقراء';

        return [
            'title'       => $title,
            'description' => 'ابحث عن كتابك المفضل في مكتبة الفقراء. تصفح وفلتر النتائج حسب التصنيف والسعر واللغة.',
            'canonical'   => route('search.results'),
            'image'       => $this->defaultImage(),
            'type'        => 'website',
            'robots'      => 'noindex,follow',
        ];
    }

    /**
     * Static pages (about, contact, privacy, terms).
     */
    public function forStatic(string $title, string $description, ?string $canonical = null): array
    {
        return [
            'title'       => $this->clipTitle($title),
            'description' => $this->clip($description),
            'canonical'   => $canonical ?? url()->current(),
            'image'       => $this->defaultImage(),
            'type'        => 'website',
        ];
    }

    /**
     * Pages that must never appear in the index (cart, account, login, etc.).
     */
    public function forNoIndex(string $title, string $description = ''): array
    {
        return [
            'title'       => $this->clipTitle($title),
            'description' => $description !== '' ? $this->clip($description) : config('seo.default_description'),
            'canonical'   => url()->current(),
            'image'       => $this->defaultImage(),
            'type'        => 'website',
            'robots'      => 'noindex,follow',
        ];
    }

    /**
     * Paginated list pages (page > 1): canonical points to page 1 + noindex,follow.
     * Pass the page-1 URL via $canonical (without ?page= query).
     */
    public function withPaginationGuard(array $seo, int $currentPage, string $page1Url): array
    {
        if ($currentPage > 1) {
            $seo['robots']    = 'noindex,follow';
            $seo['canonical'] = $page1Url;
        }
        return $seo;
    }

    /**
     * What tells a book apart from other live books with the same title, so
     * their pages don't share one title tag: its language when no other copy
     * is in that language, otherwise its publisher. Null when the title is
     * unique, or when there is nothing to tell them apart by.
     *
     * @param Collection $otherLanguages languages of the other live books with this title
     */
    public function editionLabel(Book $book, ?Collection $otherLanguages = null): ?string
    {
        // Same comparison as the database's (case- and diacritic-insensitive),
        // so "علمتني آية" and "علّمتني آية" count as one title.
        $otherLanguages ??= Book::active()->standardOnly()
            ->where('title', $book->title)
            ->whereKeyNot($book->getKey())
            ->pluck('language');

        if ($otherLanguages->isEmpty()) {
            return null;
        }

        $language = $book->language;
        if ($language && isset(Book::LANGUAGE_LABELS[$language]) && !$otherLanguages->contains($language)) {
            return 'ب' . Book::LANGUAGE_LABELS[$language];   // بالعربية, بالإنجليزية...
        }

        return $this->clean($book->publishingHouse?->name) ?: null;
    }

    /**
     * "{title} — {author} ({edition})", dropping the author before cutting the
     * title when it does not fit.
     */
    private function bookTitle(string $title, ?string $author, ?string $edition): string
    {
        $suffix     = $edition ? " ({$edition})" : '';
        $candidates = array_filter([
            $author ? "{$title} — {$author}{$suffix}" : null,
            "{$title}{$suffix}",
        ]);

        foreach ($candidates as $candidate) {
            if (mb_strlen($candidate) <= config('seo.meta_title_max')) {
                return $candidate;
            }
        }

        return $this->clipTitle(end($candidates));
    }

    /**
     * Which foreign-language tree the category sits in ('english', 'french'
     * or null for the Arabic ones), and whether it is that tree's root.
     *
     * @return array{0: ?string, 1: bool}
     */
    private function languageTree(Category $category): array
    {
        $root  = $category;
        $depth = 0;
        while ($root->parent_id && $root->parent && $depth++ < 10) {
            $root = $root->parent;
        }

        $tree = match (mb_strtolower($this->clean($root->name))) {
            self::ENGLISH_ROOT => 'english',
            self::FRENCH_ROOT  => 'french',
            default            => null,
        };

        return [$tree, $tree !== null && $root->is($category)];
    }

    private function categoryTitle(string $name, ?string $tree, bool $isRoot, string $pageLabel = ''): string
    {
        $title = match ($tree) {
            'english' => $isRoot ? 'English Books in Morocco' : Str::ucfirst($name) . ': English Books in Morocco',
            'french'  => $isRoot ? 'Livres en français au Maroc' : Str::ucfirst($name) . ' : livres en français au Maroc',
            default   => $this->arabicCategoryTitle($name),
        };

        return $this->withSiteName($title, $pageLabel);
    }

    private function arabicCategoryTitle(string $name): string
    {
        // A name with no Arabic letters (e.g. "Accessories") is used as it is.
        if (!preg_match('/\p{Arabic}/u', $name)) {
            return $name;
        }

        $label = $this->arabicCategoryLabel($name);

        // "أدب مغربي في المغرب" would say the country twice.
        return Str::contains($label, 'مغرب') ? $label : "{$label} في المغرب";
    }

    /** "روايات" stays "روايات"; "فلسفة" becomes "كتب فلسفة". */
    private function arabicCategoryLabel(string $name): string
    {
        if (!preg_match('/\p{Arabic}/u', $name)) {
            return $name;
        }

        $firstWord = explode(' ', $name)[0];

        return in_array($firstWord, self::SELF_DESCRIBING, true) ? $name : "كتب {$name}";
    }

    private function categoryDescription(string $name, ?string $tree, bool $isRoot, int $count, Collection $books): string
    {
        $titles = $this->titlesOf($books);
        $store  = config('seo.site_name_latin');

        if ($tree === 'english') {
            $n    = $count === 1 ? '1 book' : "{$count} books";
            $base = ($isRoot ? '' : Str::ucfirst($name) . ': ') . "{$n} in English at {$store}, delivered in Morocco";

            return $this->withTitles($base, $count, $titles, fn (array $t, bool $all) =>
                ($all ? ': ' : ', including ') . $this->joinList(array_map(fn ($x) => "“{$x}”", $t), ', ', ' and ') . '.');
        }

        if ($tree === 'french') {
            $n    = $count === 1 ? '1 livre' : "{$count} livres";
            $sent = $count === 1 ? 'livré' : 'livrés';
            $base = ($isRoot ? '' : Str::ucfirst($name) . ' : ') . "{$n} en français sur {$store}, {$sent} au Maroc";

            return $this->withTitles($base, $count, $titles, fn (array $t, bool $all) =>
                ($all ? ' : ' : ', dont ') . $this->joinList(array_map(fn ($x) => "« {$x} »", $t), ', ', ' et ') . '.');
        }

        return $this->arabicListing($this->arabicCategoryLabel($name), $count, $books);
    }

    /**
     * "{subject} في مكتبة الفقراء: 22 كتابًا بأسعار مناسبة مع التوصيل داخل المغرب، منها «A» و«B»."
     */
    private function arabicListing(string $subject, int $count, Collection $books): string
    {
        $site = config('seo.site_name');
        if ($count < 1) {
            return $this->clip("{$subject} في {$site}.");
        }

        // Accessories (reading lamps, bookmarks) are counted as products, not books.
        $accessories = $books->isNotEmpty() && $books->every(fn ($b) => $b->type === 'accessory');
        $counted     = $accessories ? ArabicCount::products($count) : ArabicCount::books($count);

        $price = $count === 1 ? 'بسعر مناسب' : 'بأسعار مناسبة';
        $base  = "{$subject} في {$site}: {$counted} {$price} مع التوصيل داخل المغرب";

        return $this->withTitles($base, $count, $this->titlesOf($books), function (array $t, bool $all) {
            // All of them named: "هو «A»" / "هما «A» و«B»" / "هي ..."; some of them: "منها ...".
            $lead = $all ? ['، هو ', '، هما ', '، هي '][count($t) - 1] : '، منها ';

            return $lead . implode(' و', array_map(fn ($x) => "«{$x}»", $t)) . '.';
        });
    }

    /**
     * The base sentence followed by as many of the titles (at most
     * LISTED_TITLES) as fit in the description limit.
     *
     * @param callable(array $titles, bool $all): string $list
     */
    private function withTitles(string $base, int $count, array $titles, callable $list): string
    {
        for ($k = min(self::LISTED_TITLES, count($titles)); $k > 0; $k--) {
            $text = $base . $list(array_slice($titles, 0, $k), $k === $count);
            if (mb_strlen($text) <= config('seo.meta_description_max')) {
                return $text;
            }
        }

        return $this->clip("{$base}.");
    }

    /** @return string[] distinct, cleaned titles in page order */
    private function titlesOf(Collection $books): array
    {
        return $books->map(fn ($b) => $this->clean($b->title))
            ->filter()
            ->unique(fn ($t) => mb_strtolower($t))
            ->values()
            ->all();
    }

    /** "A, B and C" with the given separators. */
    private function joinList(array $items, string $comma, string $and): string
    {
        $last = array_pop($items);

        return $items ? implode($comma, $items) . $and . $last : (string) $last;
    }

    /**
     * "{title}{suffix} - مكتبة الفقراء", or just the title and suffix when the
     * site name does not fit. The suffix (a page number) is never clipped.
     */
    private function withSiteName(string $title, string $suffix = ''): string
    {
        $full = "{$title}{$suffix} - " . config('seo.site_name');

        if (mb_strlen($full) <= config('seo.meta_title_max')) {
            return $full;
        }

        return $this->cutAtWord($this->clean($title), config('seo.meta_title_max') - mb_strlen($suffix)) . $suffix;
    }

    private function defaultImage(): string
    {
        return asset(config('seo.default_image'));
    }

    /** One line, no invisible direction marks (some titles carry U+202B), no stray spaces. */
    private function clean(?string $text): string
    {
        return trim(preg_replace(['/\p{Cf}/u', '/\s+/u'], ['', ' '], (string) $text));
    }

    private function clip(string $text): string
    {
        return $this->cutAtWord($this->clean($text), config('seo.meta_description_max'));
    }

    private function clipTitle(string $text): string
    {
        return $this->cutAtWord($this->clean($text), config('seo.meta_title_max'));
    }

    /** At most $max characters, cut at the last space rather than inside a word. */
    private function cutAtWord(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut   = mb_substr($text, 0, $max + 1);
        $space = mb_strrpos($cut, ' ');
        $cut   = $space ? mb_substr($cut, 0, $space) : mb_substr($text, 0, $max);

        return rtrim($cut, " -—|:،,");
    }

    private function bookFallbackDescription(string $title, ?string $authorName): string
    {
        $by = $authorName ? " من تأليف {$authorName}" : '';

        return "اطلب «{$title}»{$by} من " . config('seo.site_name') . '، بسعر مناسب مع التوصيل داخل المغرب.';
    }
}
