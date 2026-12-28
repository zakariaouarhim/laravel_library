<?php

namespace App\Services;

use App\Mail\StockAvailableMail;
use App\Models\Author;
use App\Models\Book;
use App\Models\PublishingHouse;
use App\Models\StockNotification;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Intervention\Image\Laravel\Facades\Image;

class BookAdminService
{
    /**
     * Process and store a book cover image as WebP with thumbnail.
     * Optionally deletes the previous image. zoomW/zoomH center-crop white
     * margins per axis (the admin modal's slider preview shows this crop).
     */
    public function processBookImage($file, ?string $oldImagePath = null, float $zoomW = 1.0, float $zoomH = 1.0): string
    {
        $imageName = time() . '_' . uniqid() . '.webp';
        $destinationPath = public_path('images/books');
        $thumbPath = public_path('images/books/thumbs');

        if (!file_exists($destinationPath)) {
            mkdir($destinationPath, 0755, true);
        }
        if (!file_exists($thumbPath)) {
            mkdir($thumbPath, 0755, true);
        }

        // Read BEFORE deleting the old file: when re-cropping an existing
        // cover, $file and $oldImagePath are the same file.
        $image = Image::read($file instanceof \Illuminate\Http\UploadedFile ? $file->getRealPath() : $file);

        if ($oldImagePath && file_exists(public_path($oldImagePath))) {
            unlink(public_path($oldImagePath));
        }

        ImageService::centerCrop($image, $zoomW, $zoomH);
        $image->scale(width: 400);
        $image->toWebp(80)->save($destinationPath . '/' . $imageName);

        $thumb = Image::read($destinationPath . '/' . $imageName);
        $thumb->scale(width: 150);
        $thumb->toWebp(75)->save($thumbPath . '/' . $imageName);

        return 'images/books/' . $imageName;
    }

    /**
     * Download a cover from a URL (enrich picker) into the standard book-image
     * pipeline (webp + thumb + large via ImageService, honoring the crop
     * sliders), deleting the previous image on success.
     */
    public function processBookImageFromUrl(string $url, ?string $oldImagePath = null, float $zoomW = 1.0, float $zoomH = 1.0): ?string
    {
        $path = app(ImageService::class)->downloadFromUrl($url, 'images/books', 'book', $zoomW, $zoomH);

        if ($path && $oldImagePath && $oldImagePath !== $path && file_exists(public_path($oldImagePath))) {
            unlink(public_path($oldImagePath));
        }

        return $path;
    }

    /**
     * Find an author by name or create a new one.
     */
    public function findOrCreateAuthor(string $name): Author
    {
        return Author::firstOrCreate(
            ['name' => trim($name)],
            ['status' => 'active']
        );
    }

    /**
     * Find a publishing house by name or create a new one.
     * Returns the ID or null if name is empty.
     *
     * The placeholder publishing_house_name shows for a book with no publisher
     * is not a name: saved back from an edit form, it made a publisher called
     * "Unknown Publisher". It means no publisher.
     */
    public function findOrCreatePublishingHouse(?string $name): ?int
    {
        $name = trim($name ?? '');
        if (empty($name) || strcasecmp($name, Book::UNKNOWN_PUBLISHER) === 0) {
            return null;
        }

        return PublishingHouse::firstOrCreate(
            ['name' => $name],
            ['status' => 'active']
        )->id;
    }

    /**
     * Tell everyone waiting for a book that it is back in stock: the "notify
     * me" subscribers (e-mail + in-app) and the users who wishlisted it
     * (in-app). The one entry point for every restock path: the product and
     * dashboard stock edits (quiet saves), BookObserver::updated for every
     * other model save (bundle and accessory edits, received shipments), and
     * OrderService for cancelled/failed/returned orders (query-builder
     * update). Before, each audience was wired to a different subset of those
     * paths and both missed some.
     *
     * Runs once the surrounding transaction commits, so a rolled-back restock
     * notifies no one and no SMTP call holds the transaction's row locks; at
     * once when there is no transaction. Guarded: the stock change is already
     * committed, so a notification failure must not turn it into an error.
     */
    public function notifyBackInStock(int $bookId): void
    {
        DB::afterCommit(function () use ($bookId) {
            try {
                if ($book = Book::find($bookId)) {
                    $notified = $this->notifyStockSubscribers($book);
                    $this->notifyWishlistUsers($book, $notified);
                }
            } catch (\Throwable $e) {
                \Log::error("Back-in-stock notifications failed for book {$bookId}: " . $e->getMessage());
            }
        });
    }

    /**
     * In-app notice to the users who wishlisted a book whose price just fell.
     * Called by BookObserver::updated for model saves (bundle and accessory
     * edits, received shipments) and by the product edit, whose quiet save
     * the observer never sees: that edit, the one the admin uses to change a
     * book's price, never sent it before. The prices are passed in because
     * by the time this runs the model no longer knows the old one.
     *
     * After commit and guarded, for the same reasons as notifyBackInStock().
     */
    public function notifyPriceDrop(int $bookId, float $oldPrice, float $newPrice): void
    {
        DB::afterCommit(function () use ($bookId, $oldPrice, $newPrice) {
            try {
                $book = Book::find($bookId);
                if (!$book) {
                    return;
                }
                $userIds = DB::table('wishlists')->where('book_id', $bookId)->distinct()->pluck('user_id');

                foreach ($userIds as $userId) {
                    UserNotification::create([
                        'user_id' => $userId,
                        'type'    => 'price_drop',
                        'title'   => 'انخفاض سعر كتاب',
                        'body'    => 'انخفض سعر «' . $book->title . '» من ' . number_format($oldPrice, 2)
                            . ' إلى ' . number_format($newPrice, 2) . ' د.م',
                        'url'     => route('moredetail2.page', $book),
                    ]);
                }
            } catch (\Throwable $e) {
                \Log::error("Price-drop notifications failed for book {$bookId}: " . $e->getMessage());
            }
        });
    }

    /**
     * E-mail + in-app notice to the users who asked to be told when the book
     * is back. Returns the ids of the users it covered. A request whose e-mail
     * fails keeps notified_at NULL, so it stays pending.
     *
     * Public for the admin «أرسل الإشعار الآن» button (stock-requests page),
     * which answers requests left pending on a book already in stock. That
     * button calls this alone, not notifyBackInStock(): the wishlist notice
     * there would tell wishlisters again about a book that came back earlier.
     */
    public function notifyStockSubscribers(Book $product): array
    {
        $notifications = StockNotification::where('book_id', $product->id)
            ->whereNull('notified_at')
            ->get();

        foreach ($notifications as $notification) {
            try {
                Mail::to($notification->email)->send(new StockAvailableMail($product));
                $notification->update(['notified_at' => now()]);
            } catch (\Exception $mailError) {
                \Log::error('Stock notification email failed for book ' . $product->id . ': ' . $mailError->getMessage());
            }

            // Guarded like the e-mail: an exception here used to end the loop,
            // so every later subscriber was never e-mailed, and nothing retries
            // them while the book stays in stock.
            if ($notification->user_id) {
                try {
                    UserNotification::create([
                        'user_id' => $notification->user_id,
                        'type'    => 'stock_available',
                        'title'   => 'الكتاب متوفر الآن',
                        'body'    => '«' . $product->title . '» أصبح متوفراً. أضفه للسلة قبل نفاد الكمية!',
                        'url'     => route('moredetail2.page', $product),
                    ]);
                } catch (\Exception $notifyError) {
                    \Log::error('Stock in-app notification failed for book ' . $product->id . ', user ' . $notification->user_id . ': ' . $notifyError->getMessage());
                }
            }
        }

        return $notifications->pluck('user_id')->filter()->all();
    }

    /**
     * In-app notice to the users who wishlisted the book, skipping those the
     * subscriber notice above already covered (one notice per user).
     */
    private function notifyWishlistUsers(Book $product, array $alreadyNotified): void
    {
        $userIds = DB::table('wishlists')
            ->where('book_id', $product->id)
            ->whereNotIn('user_id', $alreadyNotified)
            ->distinct()
            ->pluck('user_id');

        foreach ($userIds as $userId) {
            UserNotification::create([
                'user_id' => $userId,
                'type'    => 'back_in_stock',
                'title'   => 'كتاب متوفر مجدداً',
                'body'    => 'الكتاب «' . $product->title . '» أصبح متوفراً مجدداً في المكتبة',
                'url'     => route('moredetail2.page', $product),
            ]);
        }
    }
}
