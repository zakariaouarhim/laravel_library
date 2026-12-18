<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Category;
use App\Models\PublishingHouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Scout\Builder as ScoutBuilder;

class BookSearchService
{
    /**
     * Cap on Scout-returned IDs for paginated search. Past this depth, ranking
     * is lost and results fall back to the DB's natural ordering.
     */
    private const SEARCH_HIT_CAP = 500;

    /**
     * How Meilisearch treats a document that doesn't contain every query word.
     * The default, "last", drops words from the end, and Arabic suffers for
     * it: "القرآن" is split into ال + قرآن, so dropping "قرآن" left "ال" and
     * matched 872 of 1,349 books in production (13 were right). "frequency"
     * drops the most common words first, so the meaningful word survives.
     */
    private const MATCHING_STRATEGY = 'frequency';

    /** Arabic-Indic (٠-٩) and Persian (۰-۹) digits → ASCII. */
    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /**
     * Fold digits to ASCII. Arabic phone keyboards type "١٠٩" while titles
     * are stored with "109"; Book::toSearchableArray() applies the same fold
     * to the indexed title, so both sides always agree.
     */
    public static function asciiDigits(string $text): string
    {
        return strtr($text, self::DIGITS);
    }

    /** What the customer typed, cleaned up before it reaches Meilisearch. */
    public static function normalizeQuery(?string $query): string
    {
        return preg_replace('/\s+/u', ' ', self::asciiDigits(trim((string) $query)));
    }

    /**
     * The one way this app asks Meilisearch for books. Every search goes
     * through here so they all match the same way.
     *
     * Asks for ids only: the rows come from MySQL anyway, and without
     * attributesToRetrieve every hit ships its full description.
     */
    private function meili(string $query): ScoutBuilder
    {
        return Book::search(self::normalizeQuery($query), function ($index, $q, $options) {
            $options['attributesToRetrieve'] = ['id'];
            $options['matchingStrategy'] = self::MATCHING_STRATEGY;
            return $index->search($q, $options);
        });
    }

    /**
     * Autocomplete: the best active matches, eager-loaded for the dropdown.
     */
    public function search(?string $query, ?int $limit = null)
    {
        if (self::normalizeQuery($query) === '') {
            return collect();
        }

        $builder = $this->meili($query)
            ->query(fn($qb) => $qb
                ->where('status', 'active')
                ->with(['primaryAuthor:id,name', 'publishingHouse:id,name']));

        return $limit ? $builder->take($limit)->get() : $builder->get();
    }

    /**
     * Shape search() results for public JSON (autocomplete dropdowns).
     * Only the fields the dropdown renders — never serialize full Book
     * models publicly (huge payload + internal columns like cost_price).
     *
     * `url` is the canonical slug page, so a click doesn't go through the
     * /moredetail-v2/{id} 301. `image` is the 150px thumbnail: the dropdown
     * shows covers at ~50px, and the full cover is several times heavier.
     *
     * Author and publisher are the real names, or null for an item without
     * one (an accessory): the author_name / publishing_house_name accessors
     * would send the placeholders "Unknown Author" / "Unknown Publisher",
     * and header.js prints whatever it gets. It skips an empty line.
     */
    public function formatForDropdown($books): array
    {
        return collect($books)->map(fn($book) => [
            'id'                    => $book->id,
            'url'                   => route('moredetail2.page', $book),
            'title'                 => $book->title,
            'image'                 => $book->thumbnail,
            'price'                 => $book->price,
            'author_name'           => $book->primaryAuthor?->name,
            'publishing_house_name' => $book->publishingHouse?->name,
        ])->values()->all();
    }

    /**
     * Ranked ids for the results page, best first, capped at SEARCH_HIT_CAP.
     * The controller asks once and reuses the ids for the listing and the
     * sidebar counts.
     */
    public function matchingIds(?string $query): Collection
    {
        if (self::normalizeQuery($query) === '') {
            return collect();
        }

        return $this->meili($query)
            ->take(self::SEARCH_HIT_CAP)
            ->keys()
            ->map(fn($id) => (int) $id)
            ->values();
    }

    /**
     * Eloquent builder for the results page, limited to $ids. Null $ids
     * means there was no query (browse everything).
     *
     * An Eloquent builder (not Scout's) lets the caller chain whereHas,
     * whereIn and orderBy, which Scout's Meilisearch builder can't do.
     */
    public function booksQuery(?Collection $ids, bool $orderByRelevance = false): Builder
    {
        $base = Book::query()->where('status', 'active');

        if ($ids === null) {
            return $base;
        }

        if ($ids->isEmpty()) {
            return $base->whereRaw('0 = 1');
        }

        $base->whereIn('id', $ids);

        if ($orderByRelevance) {
            // Preserve Meilisearch's ranking (ids arrive best-first; ints only).
            $base->orderByRaw('FIELD(id, ' . $ids->implode(',') . ')');
        }

        return $base;
    }

    /**
     * Sidebar counts for the results page: how many matching books sit in
     * each category and each publisher. $ids null = no query (all books).
     *
     * The counts deliberately ignore the sidebar's own filters, so ticking
     * one publisher doesn't make the others disappear.
     *
     * Category counts follow the category filter in BookController: a top-level
     * category counts its own books plus its subcategories' (145 books in
     * production are linked to a subcategory only).
     *
     * @return array{categories: array<int,int>, publishers: Collection}
     */
    public function facets(?Collection $ids): array
    {
        if ($ids !== null && $ids->isEmpty()) {
            return ['categories' => [], 'publishers' => collect()];
        }

        // Exactly the books the results page can list (see searchResults()).
        $bookIds = Book::query()
            ->select('books.id')
            ->where('status', 'active')
            ->where('product_type', 'standard')
            ->when($ids !== null, fn($q) => $q->whereIn('books.id', $ids));

        $byCategory = DB::table('book_category')
            ->whereIn('book_id', $bookIds)
            ->groupBy('category_id')
            ->selectRaw('category_id, COUNT(DISTINCT book_id) AS n')
            ->pluck('n', 'category_id');

        // Top-level totals: a book counted once even if it sits in the parent
        // and in one of its children.
        $byRoot = DB::table('book_category')
            ->join('categories', 'categories.id', '=', 'book_category.category_id')
            ->whereIn('book_category.book_id', $bookIds)
            ->groupByRaw('COALESCE(categories.parent_id, categories.id)')
            ->selectRaw('COALESCE(categories.parent_id, categories.id) AS root_id, COUNT(DISTINCT book_category.book_id) AS n')
            ->pluck('n', 'root_id');

        $categories = [];
        foreach ($byCategory as $id => $n) {
            $categories[(int) $id] = (int) $n;
        }
        foreach ($byRoot as $id => $n) {
            $categories[(int) $id] = (int) $n;
        }

        return ['categories' => $categories, 'publishers' => $this->publisherCounts($bookIds)];
    }

    /**
     * The publishers of $books, most books first, each with its `books_count`.
     * $books is any query over books; its select and order are replaced on a
     * copy, so the caller's query is not changed.
     */
    public function publisherCounts(Builder $books): Collection
    {
        $counts = (clone $books)
            ->reorder()
            ->select('publishing_house_id', DB::raw('COUNT(*) AS n'))
            ->whereNotNull('publishing_house_id')
            ->groupBy('publishing_house_id')
            ->toBase()
            ->pluck('n', 'publishing_house_id');

        return PublishingHouse::active()
            ->whereIn('id', $counts->keys())
            ->get(['id', 'name'])
            ->each(fn($p) => $p->books_count = (int) $counts[$p->id])
            ->sort(fn($a, $b) => [$b->books_count, $a->name] <=> [$a->books_count, $b->name])
            ->values();
    }

    /**
     * The languages of $books with their counts, in Book::LANGUAGES order:
     * ['arabic' => 120, 'english' => 3]. $books as in publisherCounts().
     *
     * @return array<string,int>
     */
    public function languageCounts(Builder $books): array
    {
        $counts = (clone $books)
            ->reorder()
            ->select('language', DB::raw('COUNT(*) AS n'))
            ->groupBy('language')
            ->toBase()
            ->pluck('n', 'language');

        return collect(Book::LANGUAGES)
            ->filter(fn($language) => isset($counts[$language]))
            ->mapWithKeys(fn($language) => [$language => (int) $counts[$language]])
            ->all();
    }

    /**
     * The sidebar's category tree trimmed to categories that have results.
     * A top-level category stays when it or any subcategory has results.
     * $roots are fresh per request (unserialized from the cache), so
     * replacing their children relation touches nothing shared.
     */
    public function trimCategoryTree(Collection $roots, array $counts): Collection
    {
        return $roots
            ->filter(fn($root) => isset($counts[$root->id]))
            ->each(fn($root) => $root->setRelation(
                'children',
                $root->children->filter(fn($child) => isset($counts[$child->id]))->values()
            ))
            ->values();
    }

    /**
     * Lightweight admin search. ISBN exact-match goes to the DB index;
     * anything else goes through Meilisearch.
     */
    public function searchForAdmin(string $query, int $limit = 10)
    {
        $query = self::normalizeQuery($query);

        $isbnHit = Book::where('isbn', $query)
            ->select('id', 'isbn', 'title', 'author_id', 'price', 'quantity', 'cost_price')
            ->with('primaryAuthor')
            ->limit(1)
            ->get();

        if ($isbnHit->isNotEmpty()) {
            return $isbnHit;
        }

        return $this->meili($query)
            ->take($limit)
            ->query(fn($qb) => $qb
                ->select('id', 'isbn', 'title', 'author_id', 'price', 'quantity', 'cost_price')
                ->with('primaryAuthor'))
            ->get();
    }

    /**
     * Get related books based on the categories of the given book collection.
     */
    public function getRelatedBooks($books, int $limit = 10)
    {
        if ($books->isEmpty()) {
            return collect();
        }

        $mainBook    = $books->first();
        $excludedIds = $books->pluck('id')->toArray();
        $catIds      = $mainBook->categories->pluck('id')->toArray();

        // Pick random ids from a bounded recent pool instead of
        // ORDER BY RAND() over full rows (table-wide scan).
        $candidateIds = Book::whereHas('categories', fn($q) => $q->whereIn('book_category.category_id', $catIds ?: [$mainBook->category_id]))
            ->whereNotIn('id', $excludedIds)
            ->where('status', 'active')
            ->where('product_type', 'standard')
            ->latest('id')
            ->limit(200)
            ->pluck('id')
            ->shuffle()
            ->take($limit);

        if ($candidateIds->isEmpty()) {
            return collect();
        }

        return Book::whereIn('id', $candidateIds)
            ->with(['primaryAuthor', 'publishingHouse'])
            ->withCount('reviews')
            ->withAvg('reviews as reviews_avg_rating', 'rating')
            ->get()
            ->shuffle()
            ->values();
    }

    /**
     * Get sibling or child categories relative to the given category.
     */
    public function relatedCategories(int $categoryId, int $limit = 10)
    {
        $category = Category::find($categoryId);

        if (!$category) {
            return collect();
        }

        if ($category->parent_id) {
            return Category::where('parent_id', $category->parent_id)
                ->where('id', '!=', $category->id)
                ->hasLiveBooks()
                ->take($limit)
                ->get();
        }

        return Category::where('parent_id', $category->id)
            ->hasLiveBooks()
            ->take($limit)
            ->get();
    }

    /**
     * Get the most popular categories by book count.
     */
    public function popularCategories(int $limit = 10)
    {
        return Category::hasLiveBooks()
            ->withCount('books')
            ->orderByDesc('books_count')
            ->take($limit)
            ->get();
    }
}
