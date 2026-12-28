<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Events\BookViewed;
use App\Models\Book;
use App\Models\Author;
use App\Models\PublishingHouse;
use App\Models\Category;
use App\Services\BookSearchService;
use App\Services\RecommendationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Models\Follow;
use App\Models\Series;
use App\Models\HomeCarousel;
use Illuminate\Support\Facades\Auth;

class BookController extends Controller
{
    public function __construct(
        private BookSearchService $searchService,
        private RecommendationService $recommendations,
    ) {}

    public function show($id)
    {
        // Get the book with its category, category's parent, and author relationship
        $book = Book::with(['category.parent', 'categories', 'primaryAuthor', 'publishingHouse', 'reviewsWithUsers', 'quotesWithUsers'])
            ->withCount('reviews')
            ->withAvg('reviews as reviews_avg_rating', 'rating')
            ->findOrFail($id);

        // Get all authors (cached 1 hour)
        $authors = Cache::remember('active_authors', 3600, fn() => Author::active()->get());

        // Get all active publishing houses (cached 1 hour)
        $publishingHouses = Cache::remember('active_publishers', 3600, fn() => PublishingHouse::active()->get());

        // Get the primary author of this book (if using relationship)
        $primaryAuthor = $book->primaryAuthor;

        // Get other books by the same author
        $authorBooks = collect();
        if ($primaryAuthor) {
            $authorBooks = Book::with('primaryAuthor')
                ->where('author_id', $primaryAuthor->id)
                ->where('id', '!=', $book->id)
                ->withCount('reviews')->withAvg('reviews as reviews_avg_rating', 'rating')
                ->take(10)
                ->get();
        } else {
            // If no author relationship, try to find books by author name
            $authorBooks = Book::with('primaryAuthor')
                ->whereHas('primaryAuthor', fn($q) => $q->where('id', $book->author_id))
                ->where('id', '!=', $book->id)
                ->withCount('reviews')->withAvg('reviews as reviews_avg_rating', 'rating')
                ->take(10)
                ->get();
        }

        // Get related books from the same categories with author relationship
        $bookCategoryIds = $book->categories->pluck('id')->toArray();
        $relatedBooks = Book::with('primaryAuthor')
            ->whereHas('categories', fn($q) => $q->whereIn('book_category.category_id', $bookCategoryIds))
            ->where('id', '!=', $book->id)
            ->withCount('reviews')->withAvg('reviews as reviews_avg_rating', 'rating')
            ->take(10)
            ->get();

        // If no related books found in same categories, try parent category
        if ($relatedBooks->isEmpty() && $book->category && $book->category->parent_id) {
            $relatedBooks = Book::with('primaryAuthor')
                ->whereHas('categories', fn($q) => $q->where('book_category.category_id', $book->category->parent_id))
                ->where('id', '!=', $book->id)
                ->withCount('reviews')->withAvg('reviews as reviews_avg_rating', 'rating')
                ->take(10)
                ->get();
        }

        // If still no related books, get random books from same author
        if ($relatedBooks->isEmpty()) {
            $relatedBooks = $authorBooks->take(10);
        }

        // If still empty, get latest books (last resort)
        if ($relatedBooks->isEmpty()) {
            $relatedBooks = Book::with('primaryAuthor')
                ->where('id', '!=', $book->id)
                ->withCount('reviews')->withAvg('reviews as reviews_avg_rating', 'rating')
                ->latest()
                ->take(10)
                ->get();
        }

        // Get other books from the same publisher
        $publisherBooks = collect();
        if ($book->publishing_house_id) {
            $publisherBooks = Book::with('primaryAuthor')
                ->where('publishing_house_id', $book->publishing_house_id)
                ->where('id', '!=', $book->id)
                ->where('type', 'book')
                ->withCount('reviews')->withAvg('reviews as reviews_avg_rating', 'rating')
                ->take(10)
                ->get();
        }

        // Track recently viewed books in session
        $recentlyViewed = session()->get('recently_viewed', []);
        $recentlyViewed = array_diff($recentlyViewed, [$id]);
        array_unshift($recentlyViewed, (int) $id);
        $recentlyViewed = array_slice($recentlyViewed, 0, 10);
        session()->put('recently_viewed', $recentlyViewed);

        if (Auth::check()) {
            BookViewed::dispatch($book, Auth::id());
        }

        return view('moredetail', compact(
            'book',
            'relatedBooks',
            'authors',
            'publishingHouses',
            'primaryAuthor',
            'authorBooks',
            'publisherBooks'
        ));
    }

    public function showV2(Book $book)
    {
        $data = $this->getBookPageData($book->id);
        $loaded = $data['book'];

        $data['seo'] = app(\App\Services\Seo\MetaBuilder::class)->forBook($loaded);

        $schemaBuilder = app(\App\Services\Seo\SchemaBuilder::class);

        // Mirror the visible Bootstrap breadcrumb at the top of moredetail2.blade.php.
        $trail = [['label' => 'الرئيسية', 'url' => url('/')]];
        if ($loaded->category) {
            if ($loaded->category->parent) {
                $trail[] = ['label' => $loaded->category->parent->name, 'url' => route('by-category', $loaded->category->parent)];
            }
            $trail[] = ['label' => $loaded->category->name, 'url' => route('by-category', $loaded->category)];
        }
        $trail[] = ['label' => $loaded->title];

        $data['schemas'] = [
            'book'        => $schemaBuilder->forBook($loaded),
            'breadcrumbs' => $schemaBuilder->forBreadcrumbs($trail),
        ];

        // ItemList schemas for each visible carousel (only when non-empty).
        if ($data['relatedBooks']->isNotEmpty()) {
            $data['schemas']['itemlist_related'] = $schemaBuilder->forItemList($data['relatedBooks'], 1, 'كتب ذات صلة');
        }
        if ($data['seriesBooks']->isNotEmpty()) {
            $seriesName = $loaded->series?->name ?? '';
            $data['schemas']['itemlist_series'] = $schemaBuilder->forItemList(
                $data['seriesBooks'], 1, trim("باقي أجزاء {$seriesName}")
            );
        }
        if ($data['publisherBooks']->isNotEmpty()) {
            $pubName = $loaded->publishingHouse?->name ?? 'دار النشر';
            $data['schemas']['itemlist_publisher'] = $schemaBuilder->forItemList(
                $data['publisherBooks'], 1, "المزيد من {$pubName}"
            );
        }
        if ($data['alsoBoughtBooks']->isNotEmpty()) {
            $data['schemas']['itemlist_also_bought'] = $schemaBuilder->forItemList(
                $data['alsoBoughtBooks'], 1, 'عملاء آخرون اشتروا أيضاً'
            );
        }

        return view('moredetail2', $data);
    }

    private function getBookPageData($id)
    {
        $book = Book::with([
                'category.parent', 'categories', 'primaryAuthor.canonical', 'publishingHouse', 'series',
                'reviewsWithUsers', 'quotesWithUsers',
                // Extra gallery images for the thumbnail strip; one query for
                // the whole page, and the relation's own ordering is honoured.
                'images',
                'bundles' => fn($q) => $q->select('books.id', 'books.title', 'books.price', 'books.image', 'books.series_id', 'books.quantity'),
                'items'   => fn($q) => $q->orderBy('volume_number'),
            ])
            ->withCount('reviews')
            ->withAvg('reviews as reviews_avg_rating', 'rating')
            ->findOrFail($id);
        $authors = Cache::remember('active_authors', 3600, fn() => Author::active()->get());
        $publishingHouses = Cache::remember('active_publishers', 3600, fn() => PublishingHouse::active()->get());
        $primaryAuthor = $book->primaryAuthor;

        $related = $this->loadRelatedBooks($book);
        $relatedBooks    = $related['relatedBooks'];
        $authorBooks     = $related['authorBooks'];
        $publisherBooks  = $related['publisherBooks'];
        $alsoBoughtBooks = $related['alsoBoughtBooks'];
        $seriesBooks     = $related['seriesBooks'];

        // Current user's shelf status for this book
        $shelfStatus = null;
        if (auth()->check()) {
            $shelf = \App\Models\ReadingShelf::where('user_id', auth()->id())
                ->where('book_id', $id)
                ->first();
            $shelfStatus = $shelf?->status;
        }

        $recentlyViewed = session()->get('recently_viewed', []);
        $recentlyViewed = array_diff($recentlyViewed, [$id]);
        array_unshift($recentlyViewed, (int) $id);
        session()->put('recently_viewed', array_slice($recentlyViewed, 0, 10));

        return compact('book', 'relatedBooks', 'authors', 'publishingHouses', 'primaryAuthor', 'authorBooks', 'publisherBooks', 'alsoBoughtBooks', 'seriesBooks', 'shelfStatus');
    }

    /**
     * Returns the 5 related-book collections for a book detail page, scored,
     * deduplicated across carousels, and in-stock-first.
     *
     * Cached as ID arrays under `book:{id}:related_ids` (1h TTL) and hydrated
     * in a single query — cuts ~4-7 expensive queries down to 1.
     */
    private function loadRelatedBooks(Book $book): array
    {
        $cacheKey = "book:{$book->id}:related_ids";
        $ids = Cache::remember($cacheKey, 3600, fn() => $this->computeRelatedIds($book));

        $allIds = array_unique(array_merge(
            $ids['relatedBooks'], $ids['authorBooks'], $ids['publisherBooks'],
            $ids['alsoBoughtBooks'], $ids['seriesBooks']
        ));

        if (empty($allIds)) {
            $empty = collect();
            return [
                'relatedBooks'    => $empty, 'authorBooks' => $empty,
                'publisherBooks'  => $empty, 'alsoBoughtBooks' => $empty,
                'seriesBooks'     => $empty,
            ];
        }

        $byId = Book::with(['primaryAuthor', 'bundles:id,title,price,image'])
            ->withCount('reviews')
            ->withAvg('reviews as reviews_avg_rating', 'rating')
            ->whereIn('id', $allIds)
            ->get()
            ->keyBy('id');

        $resolve = fn(array $idList) => collect($idList)
            ->map(fn($id) => $byId->get($id))
            ->filter()
            ->values();

        return [
            'relatedBooks'    => $resolve($ids['relatedBooks']),
            'authorBooks'     => $resolve($ids['authorBooks']),
            'publisherBooks'  => $resolve($ids['publisherBooks']),
            'alsoBoughtBooks' => $resolve($ids['alsoBoughtBooks']),
            'seriesBooks'     => $resolve($ids['seriesBooks']),
        ];
    }

    /**
     * Compute the 5 deduplicated, in-stock-first ID arrays. Only runs on cache miss.
     */
    private function computeRelatedIds(Book $book): array
    {
        $stockSort = 'CASE WHEN quantity > 0 AND status = "active" THEN 0 ELSE 1 END';
        $bookCatIds = $book->categories->pluck('id')->toArray();
        $primaryCatId = $book->category_id;
        $usedIds = [$book->id];

        // Build candidate pool (~50): any shared category, same author, or same publisher.
        $candidates = Book::standardOnly()
            ->with('categories:id')
            ->withCount('reviews')
            ->withAvg('reviews as reviews_avg_rating', 'rating')
            ->where('id', '!=', $book->id)
            ->where(function ($q) use ($bookCatIds, $book) {
                if (!empty($bookCatIds)) {
                    $q->orWhereHas('categories', fn($c) => $c->whereIn('book_category.category_id', $bookCatIds));
                }
                if ($book->author_id) {
                    $q->orWhere('author_id', $book->author_id);
                }
                if ($book->publishing_house_id) {
                    $q->orWhere('publishing_house_id', $book->publishing_house_id);
                }
            })
            ->orderByRaw($stockSort)
            ->limit(60)
            ->get();

        // Score each candidate; pick top 10 for $relatedBooks.
        $scored = $candidates->map(function ($cand) use ($primaryCatId, $bookCatIds, $book) {
            $score = 0;
            $candCatIds = $cand->categories->pluck('id')->toArray();
            if ($primaryCatId && in_array($primaryCatId, $candCatIds)) $score += 3;
            $shared = array_intersect($bookCatIds, $candCatIds);
            $score += max(0, count($shared) - ($primaryCatId && in_array($primaryCatId, $shared) ? 1 : 0));
            if ($book->author_id && $cand->author_id === $book->author_id) $score += 1;
            if ($book->publishing_house_id && $cand->publishing_house_id === $book->publishing_house_id) $score += 1;
            $inStock = ($cand->quantity ?? 0) > 0 && $cand->status === 'active';
            return [
                'id'      => $cand->id,
                'score'   => $score,
                'rating'  => (float) ($cand->reviews_avg_rating ?? 0),
                'created' => $cand->created_at?->timestamp ?? 0,
                'in_stock' => $inStock ? 1 : 0,
            ];
        });

        $relatedIds = $scored
            ->sortBy([
                ['in_stock', 'desc'],
                ['score', 'desc'],
                ['rating', 'desc'],
                ['created', 'desc'],
            ])
            ->take(10)
            ->pluck('id')
            ->all();

        $usedIds = array_merge($usedIds, $relatedIds);

        // Author books — exclude what's already in $relatedBooks.
        $authorIds = [];
        if ($book->author_id) {
            $authorIds = Book::standardOnly()
                ->where('author_id', $book->author_id)
                ->whereNotIn('id', $usedIds)
                ->orderByRaw($stockSort)
                ->latest()
                ->limit(10)
                ->pluck('id')
                ->all();
            $usedIds = array_merge($usedIds, $authorIds);
        }

        // Publisher books — exclude what's already used.
        $publisherIds = [];
        if ($book->publishing_house_id) {
            $publisherIds = Book::standardOnly()
                ->where('publishing_house_id', $book->publishing_house_id)
                ->where('type', 'book')
                ->whereNotIn('id', $usedIds)
                ->orderByRaw($stockSort)
                ->latest()
                ->limit(10)
                ->pluck('id')
                ->all();
            $usedIds = array_merge($usedIds, $publisherIds);
        }

        // "Customers also bought" — exclude full used list.
        $alsoBoughtIds = [];
        $orderIds = DB::table('order_details')->where('book_id', $book->id)->pluck('order_id');
        if ($orderIds->isNotEmpty()) {
            $candidateIds = DB::table('order_details')
                ->whereIn('order_id', $orderIds)
                ->where('book_id', '!=', $book->id)
                ->whereNotIn('book_id', $usedIds)
                ->groupBy('book_id')
                ->orderByRaw('COUNT(*) DESC')
                ->limit(10)
                ->pluck('book_id');

            if ($candidateIds->isNotEmpty()) {
                $alsoBoughtIds = Book::standardOnly()
                    ->whereIn('id', $candidateIds)
                    ->orderByRaw($stockSort)
                    ->pluck('id')
                    ->all();
            }
        }

        // Series books — NOT deduplicated (series volumes are always relevant in their own carousel).
        $seriesIds = [];
        if ($book->series_id) {
            $seriesIds = Book::where('series_id', $book->series_id)
                ->where('id', '!=', $book->id)
                ->orderBy('volume_number')
                ->pluck('id')
                ->all();
        }

        return [
            'relatedBooks'    => $relatedIds,
            'authorBooks'     => $authorIds,
            'publisherBooks'  => $publisherIds,
            'alsoBoughtBooks' => $alsoBoughtIds,
            'seriesBooks'     => $seriesIds,
        ];
    }

    public function searchproductBooks(Request $request)
    {
        $request->validate(['query' => 'nullable|string|max:200']);

        try {
            $rawQuery = $request->input('query', '');
            $books = $this->searchService->search($rawQuery, 10);
            app(\App\Services\SearchQueryLogger::class)->log(
                $rawQuery,
                is_countable($books) ? count($books) : 0,
                'autocomplete',
                $request,
            );

            return response()->json([
                'success' => true,
                'books'   => $this->searchService->formatForDropdown($books),
            ]);
        } catch (\Exception $e) {
            \Log::error('Error in searchBooks:', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'An error occurred'], 500);
        }
    }

    // Method to show search results page
    public function searchResults(Request $request)
    {
        $request->validate([
            'query'        => 'nullable|string|max:200',
            'category'     => 'nullable|integer',
            'sort'         => 'nullable|in:newest,price_asc,price_desc,title',
            'language'     => 'nullable|string|max:50',
            'price_min'    => 'nullable|numeric|min:0',
            'price_max'    => 'nullable|numeric|min:0',
            'publishers'   => 'nullable|array',
            'publishers.*' => 'integer',
            'page'         => 'nullable|integer|min:1',
        ]);

        $query      = $request->input('query', '');
        $categoryId = $request->input('category');
        $sort       = $request->input('sort');

        // 1. Ask Meilisearch once. The ids feed both the listing and the
        // sidebar counts. null = no query, browse everything.
        $matchedIds = BookSearchService::normalizeQuery($query) !== ''
            ? $this->searchService->matchingIds($query)
            : null;

        // Sidebar: only the categories and publishers that have results, with
        // counts. Listing all of them made every results page ~650 KB of HTML.
        $facets = $this->searchService->facets($matchedIds);
        $categories = $this->searchService->trimCategoryTree(
            Cache::remember(Category::SEARCH_SIDEBAR_CACHE_KEY, 3600,
                fn() => Category::whereNull('parent_id')->with('children')->get()),
            $facets['categories']
        );
        $categoryCounts   = $facets['categories'];
        $publishingHouses = $facets['publishers'];

        // With no explicit sort, keep Meilisearch's relevance ranking.
        $builder = $this->searchService->booksQuery($matchedIds, orderByRelevance: $sort === null);
        $builder->with(['primaryAuthor', 'publishingHouse', 'categories', 'category', 'bundles:id,title,price,image'])
            ->withCount('reviews')
            ->withAvg('reviews as reviews_avg_rating', 'rating');

        // 2. Apply DB-level filters
        $builder = $this->applySearchFilters($builder, $request);

        // 3. Sort at DB level
        $builder = match ($sort) {
            'newest'     => $builder->orderByDesc('created_at'),
            'price_asc'  => $builder->orderBy('price'),
            'price_desc' => $builder->orderByDesc('price'),
            'title'      => $builder->orderBy('title'),
            default      => $query ? $builder : $builder->orderByDesc('created_at'),
        };

        // 4. DB-level pagination (paginate() runs the COUNT — don't count twice)
        $paginatedBooks = $builder->paginate(12)->appends($request->query());
        $totalSearchCount = $paginatedBooks->total();

        app(\App\Services\SearchQueryLogger::class)->log(
            $query,
            $totalSearchCount,
            'page',
            $request,
        );

        // 6. Related books (from current page results)
        $relatedBooks = $this->searchService->getRelatedBooks($paginatedBooks->getCollection());
        $totalCount = $totalSearchCount + $relatedBooks->count();

        // 7. Related categories — only rendered in the no-results state.
        $relatedCategories = collect();
        if ($paginatedBooks->isEmpty()) {
            if ($categoryId) {
                $relatedCategories = $this->searchService->relatedCategories($categoryId);
            }
            if ($relatedCategories->isEmpty()) {
                $relatedCategories = $this->searchService->popularCategories();
            }
        }

        // 8. Detect primary category from current page and reorder sidebar
        $primaryCategoryId = $paginatedBooks->getCollection()
            ->flatMap(fn($b) => $b->categories->pluck('id'))
            ->countBy()
            ->sortDesc()
            ->keys()
            ->first();

        $primaryParentId = null;
        if ($primaryCategoryId) {
            $primaryCat = Category::find($primaryCategoryId);
            $primaryParentId = $primaryCat?->parent_id ?? $primaryCategoryId;
        }

        if ($primaryParentId) {
            $categories = $categories->sortByDesc(fn($cat) => $cat->id == $primaryParentId)->values();
        }

        return view('search-results', [
            'books'              => $paginatedBooks,
            'allBooksCount'      => $totalSearchCount,
            'query'              => $query,
            'relatedBooks'       => $relatedBooks,
            'count_relatedBooks' => $totalCount,
            'categories'         => $categories,
            'categoryCounts'     => $categoryCounts,
            'relatedCategories'  => $relatedCategories,
            'publishingHouses'   => $publishingHouses,
            'primaryParentId'    => $primaryParentId,
        ]);
    }

    private function applySearchFilters($builder, Request $request)
    {
        $builder->where('product_type', 'standard');
        if ($request->input('category')) {
            // A top-level category includes its subcategories, like the
            // category page does; the sidebar counts are computed the same way.
            $categoryId  = (int) $request->input('category');
            $categoryIds = Category::where('parent_id', $categoryId)->pluck('id')->push($categoryId);
            $builder->whereHas('categories', fn($q) => $q->whereIn('categories.id', $categoryIds));
        }
        if ($request->has('publishers')) {
            $builder->whereIn('publishing_house_id', $request->input('publishers'));
        }
        if ($request->filled('language')) {
            $builder->where('language', $request->input('language'));
        }
        if ($request->filled('price_min')) {
            $builder->where('price', '>=', (float) $request->input('price_min'));
        }
        if ($request->filled('price_max')) {
            $builder->where('price', '<=', (float) $request->input('price_max'));
        }
        return $builder;
    }

    public function index()
    {
        // Categories for the homepage search bar (Index-searchbar partial).
        $categorie = Cache::remember(Category::HOME_NAV_CACHE_KEY, 3600, function () {
            return Category::whereNull('parent_id')
                ->hasLiveBooks()
                ->with(['children' => fn ($q) => $q->hasLiveBooks()])
                ->take(13)
                ->get();
        });

        // All homepage carousels (built-in "system" + admin custom), ordered and
        // resolved per the admin configuration. See HomeCarouselService.
        $homeCarousels = app(\App\Services\HomeCarouselService::class)->resolveForHomepage();

        $seo = app(\App\Services\Seo\MetaBuilder::class)->forHomepage();

        $schemaBuilder = app(\App\Services\Seo\SchemaBuilder::class);
        $schemas = [
            'website' => $schemaBuilder->forWebsite(),
        ];
        $bookStore = $schemaBuilder->forBookStore();
        if (!empty($bookStore)) {
            $schemas['bookstore'] = $bookStore;
        }

        return view('index', compact('categorie', 'homeCarousels', 'seo', 'schemas'));
    }

    public function byCategory(Request $request, Category $category)
    {
        // An empty category is hidden from the store: its page is a 404 for
        // everyone (Google included) until a book is added to it.
        abort_unless(Category::whereKey($category->id)->hasLiveBooks()->exists(), 404);

        // Get current category and its children
        $childCategoryIds = $category->children->pluck('id')->toArray();
        $allCategoryIds = array_merge([$category->id], $childCategoryIds);

        // Start the query with category filter (via pivot)
        $query = Book::standardOnly()->whereHas('categories', fn($q) => $q->whereIn('book_category.category_id', $allCategoryIds));

        // The sidebar offers only the publishers and languages this category
        // has, with counts. They ignore the filters, so ticking one publisher
        // doesn't hide the others. (Listing every publisher made each
        // category page about 357 KB of HTML.)
        $publishingHouses = $this->searchService->publisherCounts($query);
        $languages        = $this->searchService->languageCounts($query);

        // ✅ Apply publishing house filter
        if ($request->has('publishers')) {
            $query->whereIn('publishing_house_id', $request->input('publishers'));
        }

        // ✅ Apply language filter
        if ($request->filled('language')) {
            $query->where('language', $request->input('language'));
        }

        // ✅ Apply price range filters
        if ($request->filled('price_min')) {
            $query->where('price', '>=', $request->input('price_min'));
        }
        if ($request->filled('price_max')) {
            $query->where('price', '<=', $request->input('price_max'));
        }

        // Every order ends on the id, so a book never shows on two pages
        // (most books share a price). With no sort, oldest first: the order
        // the store has always listed, made explicit.
        match ($request->input('sort')) {
            'newest'     => $query->latest()->orderByDesc('books.id'),
            'price_asc'  => $query->orderBy('price')->orderBy('books.id'),
            'price_desc' => $query->orderByDesc('price')->orderBy('books.id'),
            'title'      => $query->orderBy('title')->orderBy('books.id'),
            default      => $query->orderBy('books.id'),
        };

        // Final result with pagination
        $books = $query->with(['primaryAuthor', 'publishingHouse', 'bundles:id,title,price,image'])->paginate(12)->appends($request->query());

        // A page past the last one is a 404, not an empty page.
        abort_if($books->currentPage() > $books->lastPage(), 404);

        // Sidebar: sibling/child categories with books, ordered by book count, then name
        if ($category->children->count() > 0) {
            // Parent category -> show its children
            $sidebarSource = $category->children()->hasLiveBooks()->withCount('books');
        } elseif ($category->parent) {
            // Child category -> show siblings (parent's children)
            $sidebarSource = $category->parent->children()->hasLiveBooks()->withCount('books');
        } else {
            $sidebarSource = null;
        }

        $displayCategories = $sidebarSource
            ? $sidebarSource->orderByDesc('books_count')->orderBy('name')->get()
            : collect();

        // Page 2 onwards lists other books, so Google may index it under its
        // own canonical (forCategory). Filtered or sorted views are the same
        // books again: kept out of the index, pointing at page 1.
        $seo = app(\App\Services\Seo\MetaBuilder::class)
            ->forCategory($category, $books->total(), collect($books->items()), $books->currentPage());
        if ($request->hasAny(['publishers', 'language', 'price_min', 'price_max', 'sort'])) {
            $seo['robots']    = 'noindex,follow';
            $seo['canonical'] = route('by-category', $category);
        }

        // The intro text shows on page 1 only: page 2 onwards is indexed under
        // its own canonical, and the same text on every page would repeat it.
        $intro = $books->currentPage() === 1 ? $category->editorialParagraphs() : [];
        // 'en' or 'fr' for an intro written in English or French: it reads
        // left to right, under a heading in its own language.
        $introLang = $intro ? $category->introLanguage() : null;

        $schemaBuilder = app(\App\Services\Seo\SchemaBuilder::class);
        $trail = [
            ['label' => 'الرئيسية', 'url' => url('/')],
            ['label' => 'الأقسام',  'url' => route('categories.index')],
        ];
        if ($category->parent) {
            $trail[] = ['label' => $category->parent->name, 'url' => route('by-category', $category->parent)];
        }
        $trail[] = ['label' => $category->name];

        $schemas = [
            'collection'  => $schemaBuilder->forCategory($category, collect($books->items()), $seo['canonical'], $intro),
            'breadcrumbs' => $schemaBuilder->forBreadcrumbs($trail),
        ];

        return view('by-category', compact(
            'books',
            'category',
            'publishingHouses',
            'languages',
            'displayCategories',
            'seo',
            'schemas',
            'intro',
            'introLang'
        ));
    }
}
