<?php

namespace App\Observers;

use App\Models\Book;
use App\Models\Follow;
use App\Models\UserNotification;
use App\Services\BookAdminService;
use App\Services\BookCache;

class BookObserver
{
    /**
     * Handle the Book "created" event: drop the cached homepage and notify
     * followers of the author/publisher about the new book.
     */
    public function created(Book $book): void
    {
        BookCache::forget($book->id);
        $this->notifyFollowers($book);
    }

    /**
     * Handle the Book "updated" event: drop the cached homepage and related
     * books, and tell the waiting customers when a save brings the book back
     * into stock or lowers its price. In `updated`, not `updating`, so it
     * only fires once the row is written; getOriginal() still holds the old
     * values here. The writes that skip this observer (the product and stock
     * edits, the cover job, checkout, order cancel/return) call BookCache and
     * BookAdminService themselves.
     */
    public function updated(Book $book): void
    {
        BookCache::forget($book->id);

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
        BookCache::forget($book->id);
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
