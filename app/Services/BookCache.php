<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The caches built from book rows: the homepage carousels (30 min) and each
 * book page's related-book ids (1 h). Every write to a book drops them here:
 * BookObserver for ordinary saves, and the writes that skip the observer
 * call it themselves (the product and stock edits, the cover job, checkout,
 * order cancel/return). Until 2026-12-17 only the observer did, so those
 * writes left the homepage showing the old title, price, cover or stock for
 * up to 30 minutes. It also drops the cached category menus: a category is
 * shown only while it has a book, so a book's first category can bring it back.
 */
class BookCache
{
    /**
     * Drop the caches for these books once the current transaction commits,
     * or now if none is open. Dropping them inside the transaction would let
     * a homepage request rebuild them from the pre-commit rows in between.
     * Guarded: it runs after checkout's commit, where a throw would make a
     * placed order look failed; a cache left behind expires on its own.
     */
    public static function forget(int ...$bookIds): void
    {
        DB::afterCommit(function () use ($bookIds) {
            try {
                Cache::forget(HomeCarouselService::CACHE_KEY);
                Category::forgetStorefrontCaches();

                foreach (array_unique($bookIds) as $bookId) {
                    self::forgetRelated($bookId);
                }
            } catch (\Throwable $e) {
                Log::warning('Book cache clear failed for books ' . implode(',', $bookIds) . ': ' . $e->getMessage());
            }
        });
    }

    /**
     * Drop book:{id}:related_ids for this book and for every peer in its
     * cached related sets, so peers whose cached lists point at this book
     * pick up the change too.
     */
    private static function forgetRelated(int $bookId): void
    {
        $ownKey = "book:{$bookId}:related_ids";
        $cached = Cache::get($ownKey);

        Cache::forget($ownKey);

        if (is_array($cached)) {
            $peerIds = array_unique(array_merge(
                $cached['relatedBooks']    ?? [],
                $cached['authorBooks']     ?? [],
                $cached['publisherBooks']  ?? [],
                $cached['alsoBoughtBooks'] ?? [],
                $cached['seriesBooks']     ?? [],
            ));
            foreach ($peerIds as $peerId) {
                Cache::forget("book:{$peerId}:related_ids");
            }
        }
    }
}
