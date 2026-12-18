<?php

namespace App\Services;

use App\Http\Controllers\PageController;
use App\Models\Category;
use App\Models\CategoryRedirect;
use App\Models\ReaderStagingBook;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Merges one category into another. Everything that pointed at $from (book
 * links, breadcrumbs, interest scores, homepage carousels, staged imports)
 * points at $into, then $from is deleted, as the admin delete would, and its
 * old address answers with a 301 to $into (CategoryRedirect).
 *
 * The writes go through the query builder in one transaction, so the book
 * caches are cleared here. The search index holds no categories.
 */
class CategoryMergeService
{
    /**
     * @return array{moved: int, already: int} book links moved, and books
     *         that were in both categories (they keep one link)
     */
    public function merge(Category $from, Category $into): array
    {
        if ($from->is($into)) {
            throw new \DomainException('لا يمكن دمج الفئة في نفسها.');
        }
        // A subcategory would lose its parent (the parent_id key cascades).
        if ($from->children()->exists()) {
            throw new \DomainException('هذه الفئة تحتوي على فئات فرعية: انقلها أو ادمجها أولاً.');
        }

        $result = DB::transaction(function () use ($from, $into) {
            $rows = DB::table('book_category')->where('category_id', $from->id)->get(['book_id', 'is_primary']);
            $inTarget = DB::table('book_category')->where('category_id', $into->id)
                ->whereIn('book_id', $rows->pluck('book_id'))->pluck('book_id')->flip();
            [$already, $moving] = $rows->partition(fn ($r) => isset($inTarget[$r->book_id]));

            // A book in both keeps its link to $into, which becomes its
            // primary category if the merged one was.
            DB::table('book_category')->where('category_id', $into->id)
                ->whereIn('book_id', $already->where('is_primary', 1)->pluck('book_id'))
                ->update(['is_primary' => 1, 'updated_at' => now()]);
            DB::table('book_category')->where('category_id', $from->id)
                ->whereIn('book_id', $already->pluck('book_id'))->delete();
            DB::table('book_category')->where('category_id', $from->id)
                ->update(['category_id' => $into->id, 'updated_at' => now()]);

            // books.category_id: the breadcrumb on the book page.
            $breadcrumbBooks = DB::table('books')->where('category_id', $from->id)->pluck('id');
            DB::table('books')->whereIn('id', $breadcrumbBooks)->update(['category_id' => $into->id]);

            $this->repoint('user_category_interests', 'user_id', $from->id, $into->id);
            $this->repoint('home_carousel_category', 'home_carousel_id', $from->id, $into->id);
            $this->repointStaging($from->id, $into->id);

            // Addresses that led to $from lead to $into now: still one hop.
            CategoryRedirect::where('category_id', $from->id)->update(['category_id' => $into->id]);
            // A live category can take an old address's slug later (slugs are
            // only unique among categories); the live one wins anyway, so the
            // stale row gives up the slug and keeps its id and audit.
            if ($from->slug) {
                CategoryRedirect::where('old_slug', $from->slug)->update(['old_slug' => null]);
            }
            CategoryRedirect::create([
                'old_slug'        => $from->slug,
                'old_category_id' => $from->id,
                'category_id'     => $into->id,
                'snapshot'        => [
                    'category'            => $from->getAttributes(),
                    'into_category_id'    => $into->id,
                    'book_category'       => $rows->map(fn ($r) => [
                        'book_id'       => (int) $r->book_id,
                        'is_primary'    => (bool) $r->is_primary,
                        'was_in_target' => isset($inTarget[$r->book_id]),
                    ])->values()->all(),
                    'breadcrumb_book_ids' => $breadcrumbBooks->map(fn ($id) => (int) $id)->all(),
                ],
            ]);

            $from->delete();

            return [
                'moved'   => $moving->count(),
                'already' => $already->count(),
                'books'   => $rows->pluck('book_id')->merge($breadcrumbBooks)->map(fn ($id) => (int) $id)->unique()->all(),
            ];
        });

        // Book pages and their related lists, the homepage carousels and the
        // category menus (BookCache::forget clears those too, even with no
        // book), the sitemap, and the name -> id map the import tools use.
        BookCache::forget(...$result['books']);
        Cache::forget(PageController::SITEMAP_CACHE_KEY);
        Cache::forget('category_name_to_id');
        if ($from->categorie_image) {
            Storage::disk('public')->delete($from->categorie_image);
        }

        return ['moved' => $result['moved'], 'already' => $result['already']];
    }

    /**
     * Moves a table's rows to the other category. Each table has one row per
     * owner and category, so a row whose owner already has the target is
     * dropped (for an interest score, the target's own score is kept).
     */
    private function repoint(string $table, string $owner, int $from, int $into): void
    {
        $taken = DB::table($table)->where('category_id', $into)->pluck($owner);
        DB::table($table)->where('category_id', $from)->whereIn($owner, $taken)->delete();
        DB::table($table)->where('category_id', $from)->update(['category_id' => $into]);
    }

    /** Staged reader imports keep their chosen categories. */
    private function repointStaging(int $from, int $into): void
    {
        foreach (['suggested_category_id', 'primary_category_id'] as $column) {
            DB::table('reader_staging_books')->where($column, $from)->update([$column => $into]);
        }

        ReaderStagingBook::whereNotNull('category_ids')->get(['id', 'category_ids'])
            ->filter(fn ($s) => in_array($from, array_map('intval', (array) $s->category_ids), true))
            ->each(function ($s) use ($from, $into) {
                $ids = array_map(fn ($id) => (int) $id === $from ? $into : (int) $id, (array) $s->category_ids);
                $s->category_ids = array_values(array_unique($ids));
                $s->save();
            });
    }
}
