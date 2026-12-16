<?php

namespace App\Observers;

use App\Models\Book;
use App\Models\Follow;
use App\Models\UserNotification;
use App\Services\BookAdminService;
use Illuminate\Support\Facades\Cache;

class BookObserver
{
    /**
     * Handle the Book "created" event.
     * Notify followers of the author/publisher about the new book.
     */
    public function created(Book $book): void
    {
        $this->forgetHomepageCaches();
        $this->forgetRelatedCaches($book);
        $this->notifyFollowers($book);
    }

    /**
     * Handle the Book "updating" event.
     * (Customer notices are sent from updated(), once the row is written.)
     */
    public function updating(Book $book): void
    {
        $this->forgetHomepageCaches();
        $this->forgetRelatedCaches($book);
    }

    /**
     * Handle the Book "updated" event: tell the waiting customers when a save
     * brings the book back into stock or lowers its price. In `updated`, not
     * `updating`, so it only fires once the row is written; getOriginal()
     * still holds the old values here. The product edit and the dashboard
     * stock edit save quietly and call BookAdminService themselves.
     */
    public function updated(Book $book): void
    {
        if ($book->wasChanged('quantity')
            && (int) $book->getOriginal('quantity') <= 0
            && (int) $book->quantity > 0
        ) {
            app(BookAdminService::class)->notifyBackInStock($book->id);
        }

        if ($book->wasChanged('price')
            && (float) $book->getOriginal('price') > (float) $book->price
        ) {
            app(BookAdminService::class)->notifyPriceDrop($book->id, (float) $book->getOriginal('price'), (float) $book->price);
        }
    }

    public function deleted(Book $book): void
    {
        $this->forgetHomepageCaches();
        $this->forgetRelatedCaches($book);
    }

    /**
     * Bust the cached homepage carousels that can be affected by a book
     * being created, updated, or deleted.
     */
    private function forgetHomepageCaches(): void
    {
        Cache::forget('latest_books');
        Cache::forget('popular_books');
        Cache::forget('english_books');
        Cache::forget('french_books');
        Cache::forget('accessories_home');
        // A book's series_id / language change affects which series appear in
        // the language carousels and their books_count ordering.
        Cache::forget('arabic_series_home');
        Cache::forget('english_series_home');
        // Resolved homepage carousels (built-in + custom) — rebuild on any book change.
        Cache::forget(\App\Services\HomeCarouselService::CACHE_KEY);
    }

    /**
     * Bust the book:{id}:related_ids cache for this book and every peer book
     * referenced in its cached related sets — so that newly-changed data
     * propagates into peers that may have cached lists pointing at this book.
     */
    private function forgetRelatedCaches(Book $book): void
    {
        $ownKey = "book:{$book->id}:related_ids";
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

    /**
     * Notify followers of the book's author and/or publisher.
     */
    private function notifyFollowers(Book $book): void
    {
        $notifiedUserIds = [];

        // Notify author followers
        if ($book->author_id) {
            $authorFollowers = Follow::followersOf('author', $book->author_id);
            foreach ($authorFollowers as $userId) {
                $notifiedUserIds[] = $userId;
                UserNotification::newBook($userId, $book);
            }
        }

        // Notify publisher followers (avoid duplicate if user follows both)
        if ($book->publishing_house_id) {
            $publisherFollowers = Follow::followersOf('publisher', $book->publishing_house_id);
            foreach ($publisherFollowers as $userId) {
                if (!in_array($userId, $notifiedUserIds)) {
                    UserNotification::newBook($userId, $book);
                }
            }
        }
    }
}
