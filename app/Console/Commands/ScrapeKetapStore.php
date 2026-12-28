<?php

namespace App\Console\Commands;

use App\Services\CatalogueLookupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Scrape ketapstore.com (دار كتاب للنشر والتوزيع, Cairo: the publisher's own
 * store) into the existing `catalogue_reference` table as a sixth reference
 * source. Rows are keyed `dedup_key = "kt:{product id}"`; the prefix is how the
 * review dashboard tells sources apart (there is deliberately NO `source`
 * column: `catalogue:import` drop/recreates the table from the almouggar dump,
 * so any added column would vanish).
 *
 * The site is a custom Laravel app with no JSON API, so this parses HTML.
 * robots.txt allows all crawling. The catalogue is small (336 books on
 * 2026-12-28), so every run is a full pass and an idempotent upsert: no resume.
 *
 * Verified against the live site, 2026-12-28 - four things that are NOT obvious:
 *
 *  1. The listing is the whole catalogue. `/books?page=N` pages 20 books,
 *     newest first; every id in 103..462 that the listing does not show 404s.
 *     So ids come from the listing instead of an id walk.
 *  2. Product URLs need their slug: `/product/134` 404s, `/product/134/{slug}`
 *     works. The listing's href is kept as source_url.
 *  3. Language is per session (`/languageConvert/ar|en`). An English session
 *     turns title and author into English, so the client keeps a cookie jar and
 *     switches to Arabic before anything else.
 *  4. Descriptions are nested `<p><p>…</p></p>` with &nbsp; padding. Each
 *     non-empty paragraph is kept, joined by a blank line, which is what
 *     DescriptionText::html() turns back into paragraphs.
 *
 * Data notes:
 *  - prices are EGP, not our retail DH, so price is stored null and set by the
 *    admin at review time (same as ak/bh). There is no ISBN either, so
 *    completeness tops out at 6: review these with the quality filter lowered.
 *  - every book is this one publisher's, so `edition` (what the dashboard shows
 *    as "دار النشر") is the name production already holds for it.
 *  - translated books also name a translator. catalogue_reference has no
 *    column for it (and cannot gain one, see above), so it is only counted.
 */
class ScrapeKetapStore extends Command
{
    private const BASE = 'https://ketapstore.com';
    private const PUBLISHER = 'دار كتاب للنشر والتوزيع';
    private const USER_AGENT = 'LibraryFokara/1.0 (catalogue enrichment)';
    /** Safety stop for the listing walk; the site had 17 pages on 2026-12-28. */
    private const MAX_PAGES = 200;
    private const UPSERT_CHUNK = 200;

    protected $signature = 'kt:scrape
        {--limit= : Stop after N books (smoke test)}
        {--dry-run : Fetch and report, but write nothing}
        {--delay=400 : Milliseconds to sleep between requests (be polite)}';

    protected $description = 'Scrape ketapstore.com (Dar Kitab) into catalogue_reference (dedup_key prefix "kt:")';

    private ?\GuzzleHttp\Client $client = null;

    public function handle(): int
    {
        $limit  = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;
        $dryRun = (bool) $this->option('dry-run');
        $delay  = max(0, (int) $this->option('delay')) * 1000;

        // Arabic first: without it a reused English session would scrape English titles.
        if ($this->fetch('/languageConvert/ar') === null) {
            $this->error('Could not reach ' . self::BASE . ' to switch the session to Arabic.');
            return 1;
        }

        $products = $this->listProducts($delay);
        if ($products === null) {
            return 1;
        }
        if ($limit !== null) {
            $products = array_slice($products, 0, $limit, true);
        }
        $this->info(count($products) . ' products listed' . ($dryRun ? ' [dry run]' : ''));

        $rows        = [];
        $failed      = [];
        $translated  = 0;
        $bar         = $this->output->createProgressBar(count($products));

        foreach ($products as $id => $url) {
            usleep($delay);
            $translator = null;
            $html = $this->fetch($url);
            $row  = $html !== null ? $this->toRow($id, $url, $html, $translator) : null;

            if ($row === null) {
                $failed[] = $id;
            } else {
                $rows[] = $row;
                $translated += $translator ? 1 : 0;
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine(2);

        if (!$dryRun) {
            // Query builder on purpose: CatalogueReference is read-only by
            // convention ($timestamps = false).
            foreach (array_chunk($rows, self::UPSERT_CHUNK) as $chunk) {
                DB::table('catalogue_reference')->upsert(
                    $chunk,
                    ['dedup_key'],
                    array_values(array_diff(array_keys($chunk[0]), ['dedup_key', 'created_at']))
                );
            }
        }

        foreach (array_slice($rows, 0, 3) as $sample) {
            foreach (['dedup_key', 'title', 'author', 'category', 'langue', 'completeness', 'cover_url', 'source_url', 'description'] as $key) {
                $this->line("  {$key}: " . mb_substr(str_replace("\n", ' ', (string) $sample[$key]), 0, 110));
            }
            $this->newLine();
        }

        $total = $dryRun ? '(dry run, nothing written)'
            : DB::table('catalogue_reference')->where('dedup_key', 'like', 'kt:%')->count() . ' kt rows now in catalogue_reference';
        $this->info(count($rows) . " books scraped ({$translated} with a translator, not stored). {$total}");

        if ($failed !== []) {
            $this->warn(count($failed) . ' product pages failed or were unusable: ' . implode(', ', $failed));
            return 1;
        }

        return 0;
    }

    /**
     * Walk the listing until a page adds no new product.
     *
     * @return array<int, string>|null product id => absolute product URL, newest first
     */
    private function listProducts(int $delay): ?array
    {
        $products = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $html = $this->fetch("/books?page={$page}");
            if ($html === null) {
                $this->error("Listing page {$page} failed. Nothing was written.");
                return null;
            }

            preg_match_all('#href="(https://ketapstore\.com/product/(\d+)/[^"]+)"#', $html, $m, PREG_SET_ORDER);
            $before = count($products);
            foreach ($m as [, $url, $id]) {
                $products[(int) $id] ??= html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            if (count($products) === $before) {
                return $products;
            }
            usleep($delay);
        }

        $this->error('The listing did not end within ' . self::MAX_PAGES . ' pages. Nothing was written.');
        return null;
    }

    /** GET a path or absolute URL; the body on 200, null on anything else. */
    private function fetch(string $url): ?string
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $resp = $this->client()->get($url);
                if ($resp->getStatusCode() === 200) {
                    return (string) $resp->getBody();
                }
                if ($resp->getStatusCode() === 404) {
                    return null;
                }
            } catch (\GuzzleHttp\Exception\TransferException $e) {
                // fall through to the next attempt
            }
            usleep(1500 * 1000 * $attempt);
        }

        return null;
    }

    /** One client for the run: keep-alive, and the cookie jar that holds the Arabic session. */
    private function client(): \GuzzleHttp\Client
    {
        return $this->client ??= new \GuzzleHttp\Client([
            'base_uri'        => self::BASE,
            'headers'         => ['User-Agent' => self::USER_AGENT, 'Accept' => 'text/html'],
            'cookies'         => true,
            'connect_timeout' => 10,
            'timeout'         => 25,
            'http_errors'     => false,
            'curl'            => [CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 20],
        ]);
    }

    /** One product page -> one catalogue_reference row, or null if it has no title. */
    private function toRow(int $id, string $url, string $html, ?string &$translator): ?array
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $xp = new \DOMXPath($doc);

        $page  = $xp->query('//div[contains(@class,"product-page")]')->item(0);
        $title = $page ? $this->clean((string) $xp->query('.//h1', $page)->item(0)?->textContent) : '';
        if ($title === '') {
            return null;
        }

        $people     = $this->people($xp, $page);
        $author     = implode('، ', $people['المؤلف'] ?? []);
        $translator = implode('، ', $people['المترجم'] ?? []) ?: null;

        $categories = [];
        foreach ($xp->query('//ul[contains(@class,"breadcrumb")]//a[contains(@href,"/category/")]') as $a) {
            $categories[] = $this->clean($a->textContent);
        }
        $category = implode(' / ', array_filter($categories));

        $cover       = trim((string) $xp->query('.//img[contains(@class,"img-responsive")]/@src', $page)->item(0)?->nodeValue);
        $description = $this->description($xp, $page);
        // Boxed sets carry "." or their own title as a description: that is no description.
        if ($description !== null && (!preg_match('/\p{L}/u', $description) || $description === $title)) {
            $description = null;
        }
        $title191    = mb_substr($title, 0, 191);
        $author191   = $author !== '' ? mb_substr($author, 0, 191) : null;
        $now         = now();

        $row = [
            'dedup_key'         => 'kt:' . $id,
            'scraped_book_id'   => $id,
            'isbn'              => null, // the site publishes none
            'title'             => $title191,
            'title_normalized'  => mb_substr(CatalogueLookupService::normalize($title191), 0, 191),
            'author'            => $author191,
            'author_normalized' => $author191 ? mb_substr(CatalogueLookupService::normalize($author191), 0, 191) : null,
            'description'       => $description,
            'price'             => null, // site prices are EGP, not our retail; admin sets it at review
            'cover_url'         => $cover !== '' ? $cover : null,
            'category'          => $category !== '' ? mb_substr($category, 0, 191) : null,
            'edition'           => self::PUBLISHER,
            'langue'            => $this->langueFor($title, $description),
            'pages'             => null,
            'dimensions'        => null,
            'source_url'        => $url,
            'completeness'      => 0,
            'source_last_seen'  => $now,
            'created_at'        => $now,
            'updated_at'        => $now,
        ];
        $row['completeness'] = $this->completeness($row);

        return $row;
    }

    /**
     * Author and translator are each an <a><h2><span>LABEL :</span><span>NAME</span></h2></a>.
     *
     * @return array<string, string[]> label without the colon => names
     */
    private function people(\DOMXPath $xp, \DOMNode $page): array
    {
        $people = [];

        foreach ($xp->query('.//a[contains(@href,"/author/") or contains(@href,"/translator/")]/h2', $page) as $h2) {
            $spans = $xp->query('./span', $h2);
            if ($spans->length < 2) {
                continue;
            }
            $label = $this->clean(str_replace(':', '', $spans->item(0)->textContent));
            $name  = $this->clean($spans->item(1)->textContent);
            // Books with no named author link to a placeholder author called "....".
            if ($label !== '' && preg_match('/\p{L}/u', $name)) {
                $people[$label][] = $name;
            }
        }

        return $people;
    }

    /**
     * Non-empty paragraphs of div.description, joined by a blank line. A <br>
     * inside a paragraph stays a line break: textContent alone would run
     * "…دليل.<br>في…" together into "دليل.في".
     */
    private function description(\DOMXPath $xp, \DOMNode $page): ?string
    {
        $box = $xp->query('.//div[contains(@class,"description")]', $page)->item(0);
        if (!$box) {
            return null;
        }

        // An XPath result is a snapshot, so replacing nodes while walking it is safe.
        foreach ($xp->query('.//br', $box) as $br) {
            $br->parentNode->replaceChild($box->ownerDocument->createTextNode("\n"), $br);
        }

        $paragraphs = [];
        foreach ($xp->query('.//p', $box) as $p) {
            $paragraphs[] = $this->cleanLines($p->textContent);
        }
        $paragraphs = array_filter($paragraphs);
        if ($paragraphs === []) {
            $paragraphs = array_filter([$this->cleanLines($box->textContent)]);
        }

        return $paragraphs !== [] ? implode("\n\n", $paragraphs) : null;
    }

    /** clean() each line, dropping the empty ones. */
    private function cleanLines(string $text): string
    {
        return implode("\n", array_filter(array_map([$this, 'clean'], explode("\n", $text))));
    }

    /** Collapse whitespace, including the &nbsp; padding the site's editor leaves. */
    private function clean(string $text): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /**
     * An Egyptian publisher: Arabic script wins, Latin-only is English. The
     * title decides; a title with no letters at all («1984», published both in
     * Arabic and in English) falls back to the description.
     */
    private function langueFor(string $title, ?string $description): ?string
    {
        foreach ([$title, (string) $description] as $text) {
            if (preg_match('/\p{Arabic}/u', $text)) {
                return 'Arabe';
            }
            if (preg_match('/\p{Latin}/u', $text)) {
                return 'Anglais';
            }
        }

        return null;
    }

    /** Honest 0-8 score on the same fields every other source is scored on. */
    private function completeness(array $row): int
    {
        $fields = ['title', 'author', 'isbn', 'description', 'price', 'cover_url', 'category', 'langue'];

        return count(array_filter($fields, fn ($f) => !empty($row[$f])));
    }
}
