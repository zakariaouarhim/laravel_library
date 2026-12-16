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
     */
    public function findOrCreatePublishingHouse(?string $name): ?int
    {
        $name = trim($name ?? '');
        if (empty($name)) {
            return null;
        }

        return PublishingHouse::firstOrCreate(
            ['name' => $name],
            ['status' => 'active']
        )->id;
    }

    /**
     * notifyStockSubscribers() for a book that just came back into stock by
     * any path other than the product edit (which calls it directly): order
     * cancellations/returns via OrderService, and every loud model save via
     * BookObserver (bundle and accessory edits, received shipments). Before
     * these two hooks, those paths restocked books silently and the
     * subscribers waited forever.
     *
     * Runs once the surrounding transaction commits, so a rolled-back restock
     * e-mails no one and no SMTP call holds the transaction's row locks; at
     * once when there is no transaction. Guarded: the stock change is already
     * committed, so a notification failure must not turn it into an error.
     */
    public function notifyStockSubscribersAfterCommit(int $bookId): void
    {
        DB::afterCommit(function () use ($bookId) {
            try {
                if ($book = Book::find($bookId)) {
                    $this->notifyStockSubscribers($book);
                }
            } catch (\Throwable $e) {
                \Log::error("Restock notifications failed for book {$bookId}: " . $e->getMessage());
            }
        });
    }

    /**
     * Notify users who subscribed to stock alerts for a book.
     * Sends email + creates in-app notification.
     */
    public function notifyStockSubscribers(Book $product): void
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
    }
}
