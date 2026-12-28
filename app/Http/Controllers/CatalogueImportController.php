<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Category;
use App\Models\CatalogueReference;
use App\Models\CatalogueReview;
use App\Models\Series;
use App\Services\BookImportService;
use App\Services\BookIngestionService;
use App\Services\CatalogueDraftService;
use App\Services\CategoryKeywordSuggester;
use App\Services\DescriptionRewriteService;
use App\Services\EnrichPreviewService;
use App\Services\ImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin-only browser over the ~81k-row reference catalogue: filter, review and
 * approve items into real Books. Reuses the reader-import review UX. Per-row
 * state lives in catalogue_reviews (the catalogue table itself is read-only).
 */
class CatalogueImportController extends Controller
{
    private const PER_PAGE = 24;

    /** langue (source) -> our language code. */
    private const LANG_MAP = [
        'arabe' => 'arabic', 'français' => 'french', 'francais' => 'french',
        'anglais' => 'english', 'espagnol' => 'spanish', 'allemand' => 'german',
    ];

    /** our language code -> a langue LIKE token for filtering. */
    private const LANG_FILTER = [
        'arabic' => 'Arabe', 'french' => 'Français', 'english' => 'Anglais',
        'spanish' => 'Espagnol', 'german' => 'Allemand',
    ];

    public function index()
    {
        return view('admin.catalogue-import.index', [
            'categories' => $this->categoryOptions(),
            'series'     => Series::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Paginated catalogue rows + filters + status counts. */
    public function list(Request $request, CategoryKeywordSuggester $suggester): JsonResponse
    {
        $data = $request->validate([
            'status'           => 'nullable|in:pending,imported,skipped,all',
            'page'             => 'nullable|integer|min:1',
            'q'                => 'nullable|string|max:191',
            'language'         => 'nullable|in:arabic,french,english,spanish,german',
            'min_completeness' => 'nullable|integer|min:0|max:8',
            'has_description'  => 'nullable|boolean',
            'hide_in_store'    => 'nullable|boolean',
            'source'           => 'nullable|in:almouggar,bod,lm,ak,api,bh,kt',
        ]);

        $status = $data['status'] ?? 'pending';
        $minC   = $data['min_completeness'] ?? 7;

        $query = CatalogueReference::query()
            ->leftJoin('catalogue_reviews', 'catalogue_reviews.catalogue_reference_id', '=', 'catalogue_reference.id')
            ->select('catalogue_reference.*', 'catalogue_reviews.status as review_status', 'catalogue_reviews.book_id as review_book_id')
            ->where('catalogue_reference.completeness', '>=', $minC)
            ->when($status === 'pending',  fn($q) => $q->whereNull('catalogue_reviews.id'))
            ->when($status === 'imported', fn($q) => $q->where('catalogue_reviews.status', 'imported'))
            ->when($status === 'skipped',  fn($q) => $q->where('catalogue_reviews.status', 'skipped'))
            // Source is encoded in the dedup_key prefix ("bod:…"/"lm:…"), not a
            // column: catalogue:import drop/recreates the table, a column wouldn't
            // survive. almouggar rows carry no prefix.
            ->when(($data['source'] ?? '') === 'bod', fn($q) => $q->where('catalogue_reference.dedup_key', 'like', 'bod:%'))
            ->when(($data['source'] ?? '') === 'lm', fn($q) => $q->where('catalogue_reference.dedup_key', 'like', 'lm:%'))
            ->when(($data['source'] ?? '') === 'ak', fn($q) => $q->where('catalogue_reference.dedup_key', 'like', 'ak:%'))
            ->when(($data['source'] ?? '') === 'api', fn($q) => $q->where('catalogue_reference.dedup_key', 'like', 'api:%'))
            ->when(($data['source'] ?? '') === 'bh', fn($q) => $q->where('catalogue_reference.dedup_key', 'like', 'bh:%'))
            ->when(($data['source'] ?? '') === 'kt', fn($q) => $q->where('catalogue_reference.dedup_key', 'like', 'kt:%'))
            ->when(($data['source'] ?? '') === 'almouggar', fn($q) => $q
                ->where('catalogue_reference.dedup_key', 'not like', 'bod:%')
                ->where('catalogue_reference.dedup_key', 'not like', 'lm:%')
                ->where('catalogue_reference.dedup_key', 'not like', 'ak:%')
                ->where('catalogue_reference.dedup_key', 'not like', 'api:%')
                ->where('catalogue_reference.dedup_key', 'not like', 'bh:%')
                ->where('catalogue_reference.dedup_key', 'not like', 'kt:%'))
            ->when(!empty($data['language']), fn($q) => $q->where('catalogue_reference.langue', 'like', '%' . self::LANG_FILTER[$data['language']] . '%'))
            ->when(!empty($data['has_description']), fn($q) => $q->whereNotNull('catalogue_reference.description')->where('catalogue_reference.description', '<>', ''))
            ->when(!empty($data['q']), function ($q) use ($data) {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $data['q']) . '%';
                $q->where(fn($w) => $w->where('catalogue_reference.title', 'like', $like)
                    ->orWhere('catalogue_reference.author', 'like', $like)
                    ->orWhere('catalogue_reference.isbn', 'like', $like));
            })
            ->when(!empty($data['hide_in_store']), fn($q) => $q->whereNotExists(fn($sub) => $sub
                ->from('books')
                ->whereColumn('books.isbn', 'catalogue_reference.isbn')
                ->whereNotNull('catalogue_reference.isbn')))
            ->orderByDesc('catalogue_reference.completeness')
            ->orderBy('catalogue_reference.id');

        $page = $query->paginate(self::PER_PAGE);

        // Which of this page's ISBNs already exist as real books (dedup hint).
        $inStore = Book::whereIn('isbn', collect($page->items())->pluck('isbn')->filter()->all())
            ->pluck('isbn')->all();
        $inStore = array_flip($inStore);

        return response()->json([
            'books'     => collect($page->items())->map(fn($r) => $this->present($r, $inStore, $suggester))->values(),
            'has_more'  => $page->hasMorePages(),
            'next_page' => $page->currentPage() + 1,
            'total'     => $page->total(),
            'counts'    => $this->counts(),
        ]);
    }

    /** Global status counts for the header. */
    private function counts(): array
    {
        $total    = CatalogueReference::count();
        $imported = CatalogueReview::where('status', 'imported')->count();
        $skipped  = CatalogueReview::where('status', 'skipped')->count();

        return [
            'total'    => $total,
            'imported' => $imported,
            'skipped'  => $skipped,
            'pending'  => $total - $imported - $skipped,
        ];
    }

    /** Serialize a catalogue row for the grid + detail modal. */
    private function present($r, array $inStore, CategoryKeywordSuggester $suggester): array
    {
        $language  = $this->mapLangue($r->langue);
        $suggested = $suggester->suggest($r->title, $r->edition, $language);

        return [
            'id'          => $r->id,
            'name'        => $r->title,
            'author'      => $r->author,
            'isbn'        => $r->isbn,
            'page_num'    => (int) preg_replace('/\D/', '', (string) $r->pages) ?: null,
            'publisher'   => $r->edition, // `edition` holds the publisher
            'language'    => $language,
            'price'       => $this->parsePrice($r->price),
            'description' => $r->description,
            'cover_url'   => CatalogueReference::normalizeCoverUrl($r->cover_url),
            'completeness' => (int) $r->completeness,
            'category_ids'         => $suggested['category_ids'],
            'primary_category_id'  => $suggested['primary_category_id'],
            'in_store'    => isset($r->isbn) && isset($inStore[$r->isbn]),
            'status'      => $r->review_status ?: 'pending',
            'book_id'     => $r->review_book_id,
        ];
    }

    /**
     * "Find this book" step 1: answer which kind of "not found" this is, before
     * spending ~30s of API calls. The grid hides rows by default (hide_in_store
     * and completeness >= 7), so a book the admin can't see may well be sitting
     * in the store already, or in the catalogue just below the quality cut —
     * and API-creating it in either case makes a duplicate.
     */
    public function find(Request $request, CategoryKeywordSuggester $suggester): JsonResponse
    {
        $data = $request->validate([
            'q' => 'required|string|max:191',
        ]);
        $q    = trim($data['q']);
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $isbn = BookImportService::normalizeIsbn($q);

        // Deliberately a direct query rather than BookSearchService::searchForAdmin:
        // that one needs Meilisearch up and selects cost_price, which must not
        // reach the browser.
        $inStore = Book::query()
            ->when($isbn, fn($b) => $b->where('isbn', $isbn), fn($b) => $b->where('title', 'like', $like))
            ->with('primaryAuthor:id,name')
            ->limit(5)
            ->get(['id', 'title', 'isbn', 'image', 'author_id', 'quantity'])
            ->map(fn($b) => [
                'id'       => $b->id,
                'title'    => $b->title,
                'isbn'     => $b->isbn,
                'author'   => $b->primaryAuthor->name ?? null,
                'image'    => $b->image,
                'quantity' => $b->quantity,
                // There is no per-product edit route; the products list pre-fills
                // its search box from ?search= (product.blade.php:68).
                'edit_url' => route('admin.products.index', ['search' => $b->isbn ?: $b->title]),
            ]);

        // The catalogue, with every dashboard filter deliberately OFF.
        $rows = CatalogueReference::query()
            ->leftJoin('catalogue_reviews', 'catalogue_reviews.catalogue_reference_id', '=', 'catalogue_reference.id')
            ->select('catalogue_reference.*', 'catalogue_reviews.status as review_status', 'catalogue_reviews.book_id as review_book_id')
            ->where(fn($w) => $w->where('catalogue_reference.title', 'like', $like)
                ->orWhere('catalogue_reference.author', 'like', $like)
                ->orWhere('catalogue_reference.isbn', 'like', $like))
            ->orderByDesc('catalogue_reference.completeness')
            ->limit(12)
            ->get();

        $inCatalogue = $rows->map(fn($r) => $this->present($r, [], $suggester) + [
            'source' => $this->sourceOf($r->dedup_key),
        ]);

        return response()->json([
            'success'       => true,
            'query'         => $q,
            'in_store'      => $inStore,
            'in_catalogue'  => $inCatalogue,
            // Only worth paying for the APIs when our own data has nothing.
            'suggest_api'   => $inStore->isEmpty() && $inCatalogue->isEmpty(),
        ]);
    }

    /**
     * "Find this book" step 2: query the web sources and return ONE merged draft
     * (they all describe the same book). Read-only — nothing is written until
     * the admin adopts it. resolveSources* are the fetch-only variants, 24h
     * cached, and they carry the Google 503 retry.
     */
    public function apiSearch(Request $request, BookIngestionService $ingestion, CatalogueDraftService $drafts): JsonResponse
    {
        $data = $request->validate([
            'title'    => 'nullable|string|max:191',
            'author'   => 'nullable|string|max:191',
            'isbn'     => 'nullable|string|max:32',
            'language' => 'required|in:arabic,english,french,spanish,german',
        ]);

        $title  = trim((string) ($data['title'] ?? ''));
        $author = trim((string) ($data['author'] ?? ''));
        $isbn   = BookImportService::normalizeIsbn($data['isbn'] ?? null);
        $isbn   = $isbn && in_array(strlen($isbn), [10, 13], true) ? $isbn : null;

        if ($title === '' && !$isbn) {
            return response()->json(['success' => false, 'message' => 'أدخل عنوانًا أو ISBN للبحث.'], 422);
        }

        try {
            $sources = $isbn
                ? $ingestion->resolveSourcesByIsbn($isbn, $data['language'])
                : $ingestion->resolveSources($title, $author, $data['language']);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'تعذّر الاتصال بالمصادر: ' . $e->getMessage()], 502);
        }

        if ($sources === []) {
            return response()->json([
                'success' => true,
                'found'   => false,
                'message' => 'لم يتم العثور على الكتاب في أي مصدر.',
            ]);
        }

        $draft = $drafts->mergeSources($sources, $title, $author);

        return response()->json([
            'success'       => true,
            'found'         => true,
            'search_method' => $isbn ? 'ISBN' : 'title+author',
            'sources'       => array_keys($sources),
            'draft'         => $draft,
            'language'      => $data['language'],
        ]);
    }

    /**
     * "Find this book" step 3: persist the draft as an `api:` catalogue row and
     * hand back the same payload the grid uses, so the frontend can drop the
     * card straight in — which also sidesteps the default completeness filter
     * hiding a fresh row.
     */
    public function adopt(Request $request, CatalogueDraftService $drafts, CategoryKeywordSuggester $suggester): JsonResponse
    {
        $data = $request->validate([
            'title'       => 'required|string|max:191',
            'author'      => 'nullable|string|max:191',
            'isbn'        => 'nullable|string|max:32',
            'description' => 'nullable|string',
            'publisher'   => 'nullable|string|max:191',
            'pages'       => 'nullable|integer|min:0|max:100000',
            'cover_url'   => 'nullable|url|max:2000',
            'category'    => 'nullable|string|max:191',
            'language'    => 'required|in:arabic,english,french,spanish,german',
        ]);

        try {
            $row = $drafts->adopt($data, $data['language']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        // Re-read through the same leftJoin the grid uses, so review state is present.
        $presented = CatalogueReference::query()
            ->leftJoin('catalogue_reviews', 'catalogue_reviews.catalogue_reference_id', '=', 'catalogue_reference.id')
            ->select('catalogue_reference.*', 'catalogue_reviews.status as review_status', 'catalogue_reviews.book_id as review_book_id')
            ->where('catalogue_reference.id', $row->id)
            ->first();

        $inStore = $row->isbn && Book::where('isbn', $row->isbn)->exists() ? [$row->isbn => true] : [];

        return response()->json([
            'success' => true,
            'book'    => $this->present($presented, $inStore, $suggester),
        ]);
    }

    /** dedup_key prefix -> the source key the dashboard filter uses. */
    private function sourceOf(?string $dedupKey): string
    {
        foreach (['bod', 'lm', 'ak', 'api', 'bh', 'kt'] as $prefix) {
            if (str_starts_with((string) $dedupKey, $prefix . ':')) {
                return $prefix;
            }
        }

        return 'almouggar';
    }

    /** Enrich preview from all sources (shared with reader-import). */
    public function enrichPreview(Request $request, CatalogueReference $catalogue, EnrichPreviewService $enricher): JsonResponse
    {
        $name     = (string) $request->input('name', $catalogue->title);
        $author   = (string) $request->input('author', $catalogue->author ?? '');
        $isbnIn   = $request->input('isbn', $catalogue->isbn);
        $language = $request->input('language') ?: $this->mapLangue($catalogue->langue) ?: 'arabic';

        $result = $enricher->preview($name, $author, $isbnIn, $language, [
            'description' => $catalogue->description,
            'page_num'    => (int) preg_replace('/\D/', '', (string) $catalogue->pages) ?: null,
            'publisher'   => $catalogue->edition,
            'language'    => $this->mapLangue($catalogue->langue),
            'isbn'        => $isbnIn,
        ]);

        return response()->json($result['body'], $result['status']);
    }

    /** AI-rewrite the description for SEO. No persistence — returns the text. */
    public function rewriteDescription(Request $request, CatalogueReference $catalogue, DescriptionRewriteService $rewriter): JsonResponse
    {
        $data = $request->validate([
            'name'        => 'nullable|string|max:500',
            'author'      => 'nullable|string|max:300',
            'description' => 'nullable|string',
            'language'    => 'nullable|in:arabic,english,french',
        ]);

        $name        = trim($data['name'] ?? '') ?: $catalogue->title;
        $author      = $data['author'] ?? $catalogue->author;
        $language    = $data['language'] ?? $this->mapLangue($catalogue->langue) ?: 'arabic';
        $description = trim($data['description'] ?? '') ?: (string) $catalogue->description;

        if ($description === '') {
            return response()->json(['success' => false, 'message' => 'لا يوجد وصف لإعادة صياغته.'], 422);
        }

        $result = $rewriter->rewrite($name, $author, $description, $language);

        if (!$result['ok']) {
            return response()->json(['success' => false, 'message' => 'فشلت إعادة الصياغة: ' . $result['error']], 502);
        }

        return response()->json(['success' => true, 'description' => $result['text']]);
    }

    /** Process an uploaded cover to webp. No persistence — returns the path. */
    public function uploadImage(Request $request, CatalogueReference $catalogue, ImageService $imageService): JsonResponse
    {
        $request->validate(['image' => 'required|image|max:5120']);

        $path = $imageService->processLocalFile($request->file('image')->getRealPath(), 'images/books', 'cat_' . $catalogue->id);

        if (!$path) {
            return response()->json(['success' => false, 'message' => 'تعذّر معالجة الصورة.'], 500);
        }

        return response()->json(['success' => true, 'path' => $path, 'image_version' => time()]);
    }

    /** Download a cover from a URL to webp. No persistence — returns the path. */
    public function imageFromUrl(Request $request, CatalogueReference $catalogue, ImageService $imageService): JsonResponse
    {
        $data = $request->validate(['url' => 'required|url']);

        $path = $imageService->downloadFromUrl($data['url'], 'images/books', 'cat_' . $catalogue->id);

        if (!$path) {
            return response()->json(['success' => false, 'message' => 'تعذّر تنزيل الصورة.'], 500);
        }

        return response()->json(['success' => true, 'path' => $path, 'image_version' => time()]);
    }

    /** Approve a catalogue item: create the real Book, then record the review. */
    public function approve(Request $request, CatalogueReference $catalogue, BookImportService $importer): JsonResponse
    {
        $existing = CatalogueReview::where('catalogue_reference_id', $catalogue->id)->first();
        if ($existing && $existing->status === 'imported') {
            return response()->json(['success' => false, 'message' => 'سبق استيراد هذا العنصر.'], 409);
        }

        // Clean enrich-sourced values so they can't hard-fail validation or
        // overflow the books columns (isbn varchar 17, title varchar 191).
        $request->merge([
            'isbn' => BookImportService::normalizeIsbn($request->input('isbn')),
            'name' => mb_substr(trim((string) $request->input('name')), 0, 191),
        ]);

        $data = $request->validate([
            'name'                => 'required|string|max:500',
            'author'              => 'nullable|string|max:300',
            'author_id'           => 'nullable|integer|exists:authors,id',
            'isbn'                => 'nullable|string|max:20',
            'page_num'            => 'nullable|integer|min:0',
            'publisher'           => 'nullable|string|max:300',
            'series_id'           => 'nullable|integer|exists:series,id',
            // volume_number is an unsigned SMALLINT, so without a ceiling a
            // bigger number is a database error (500) instead of a 422.
            'volume_number'       => 'nullable|integer|min:1|max:65535',
            'language'            => 'required|in:arabic,english,french',
            'price'               => 'required|numeric|min:0',
            'description'         => 'nullable|string',
            'quantity'            => 'required|integer|min:0',
            'category_ids'        => 'required|array|min:1',
            'category_ids.*'      => 'integer|exists:categories,id',
            'primary_category_id' => 'required|integer|in_array:category_ids.*',
            'custom_image'        => 'nullable|string|max:255',
            'image_zoom_w'        => 'nullable|numeric|min:1|max:3',
            'image_zoom_h'        => 'nullable|numeric|min:1|max:3',
            'rewritten'           => 'nullable|boolean',
            'original_description' => 'nullable|string',
            'force'               => 'nullable|boolean',
        ]);

        if (empty($data['force'])) {
            $dupe = Book::where('title', $data['name'])
                ->orWhere(fn($q) => $q->whereNotNull('isbn')->where('isbn', $data['isbn'] ?: '__none__'))
                ->first();
            if ($dupe) {
                return response()->json([
                    'success'   => false,
                    'duplicate' => true,
                    'message'   => 'يوجد كتاب بنفس العنوان أو ISBN. أعد الإرسال للتأكيد أو تخطَّ.',
                ], 409);
            }
        }

        // Cover: an admin-replaced webp is already in public/; else download the
        // catalogue's remote cover. zoom_w/zoom_h center-crop white margins
        // away, per axis (matches the live preview in the modal).
        $cover = [
            'prefix' => 'cat_' . $catalogue->id,
            'zoom_w' => (float) ($data['image_zoom_w'] ?? 1),
            'zoom_h' => (float) ($data['image_zoom_h'] ?? 1),
        ];
        if (!empty($data['custom_image'])) {
            $cover['webp'] = $data['custom_image'];
        } elseif ($catalogue->coverUrl()) {
            $cover['url'] = $catalogue->coverUrl();
        }

        try {
            $book = $importer->create(
                $data,
                $cover,
                ['rewritten' => !empty($data['rewritten']), 'original_description' => $data['original_description'] ?? null],
                fn(Book $book) => CatalogueReview::updateOrCreate(
                    ['catalogue_reference_id' => $catalogue->id],
                    ['status' => 'imported', 'book_id' => $book->id, 'reviewed_at' => now()]
                )
            );

            $response = ['success' => true, 'book_id' => $book->id, 'message' => 'تم إنشاء الكتاب.'];
            if (BookImportService::coverMissing($book, $cover)) {
                $response['warning'] = 'تم إنشاء الكتاب، لكن تعذّر تنزيل صورة الغلاف. أضِف الصورة يدويًا من تحرير الكتاب.';
            }

            return response()->json($response);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /** Mark a catalogue item as skipped. */
    public function skip(CatalogueReference $catalogue): JsonResponse
    {
        $review = CatalogueReview::firstOrNew(['catalogue_reference_id' => $catalogue->id]);
        if ($review->status === 'imported') {
            return response()->json(['success' => false, 'message' => 'العنصر مستورد بالفعل.'], 409);
        }
        $review->fill(['status' => 'skipped', 'reviewed_at' => now()])->save();

        return response()->json(['success' => true]);
    }

    /** Send a skipped item back to pending (delete its review row). */
    public function unskip(CatalogueReference $catalogue): JsonResponse
    {
        CatalogueReview::where('catalogue_reference_id', $catalogue->id)
            ->where('status', 'skipped')
            ->delete();

        return response()->json(['success' => true]);
    }

    /** 'Arabe / Français' -> first recognized code; null if none. */
    private function mapLangue(?string $langue): ?string
    {
        if (!$langue) {
            return null;
        }
        foreach (preg_split('/[\/,]/', $langue) as $part) {
            $key = mb_strtolower(trim($part));
            if (isset(self::LANG_MAP[$key])) {
                return self::LANG_MAP[$key];
            }
        }
        return null;
    }

    /** "50,00 DH" -> 50.00 */
    private function parsePrice(?string $price): float
    {
        if (!$price) {
            return 0.0;
        }
        $clean = preg_replace('/[^\d,\.]/', '', $price);
        // Moroccan format uses comma as the decimal separator.
        $clean = str_replace(',', '.', str_replace('.', '', $clean));

        return round((float) $clean, 2);
    }

    /** Category tree for the review screen (bold parents + ── children). */
    private function categoryOptions(): array
    {
        $cats     = Category::orderBy('name')->get(['id', 'name', 'parent_id']);
        $byParent = $cats->groupBy('parent_id');

        $result  = [];
        $emitted = [];

        foreach ($cats->whereNull('parent_id')->sortBy('name') as $parent) {
            $result[]             = ['id' => $parent->id, 'name' => $parent->name, 'parent' => true];
            $emitted[$parent->id] = true;

            foreach (($byParent[$parent->id] ?? collect())->sortBy('name') as $child) {
                $result[]            = ['id' => $child->id, 'name' => $child->name, 'parent' => false];
                $emitted[$child->id] = true;
            }
        }

        foreach ($cats as $c) {
            if (!isset($emitted[$c->id])) {
                $result[] = ['id' => $c->id, 'name' => $c->name, 'parent' => false];
            }
        }

        return $result;
    }
}
