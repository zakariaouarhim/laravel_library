<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Additional product images (the gallery), beyond the single `books.image`
 * cover. Serves books, accessories and bundles alike — all three are rows in
 * `books`.
 *
 * Lives apart from BookAdminService on purpose: that class is already a large
 * grab-bag, and the one thing this class exists to get right — removing ALL
 * THREE on-disk variants when an image is deleted — is a bug BookAdminService
 * still has for covers.
 */
class BookGalleryService
{
    /**
     * Per-product cap. MySQL cannot express it, so it is enforced in PHP:
     * cosmetically in the panel, per request in StoreBookImagesRequest, and
     * authoritatively here in add() against the live row count.
     */
    public const MAX_IMAGES = 8;

    /**
     * Deliberately the SAME directory as the covers. public/images/books,
     * /thumbs and /large already exist and are already www-data-writable on the
     * VPS. A gallery/ subtree would mean three NEW directories created by PHP's
     * mkdir(0755) as whoever happens to run first — exactly the 2026-11-19
     * incident (images/books/large was root:root, so the large variant silently
     * never wrote), made worse by ImageService::saveLargeVariant() swallowing
     * that failure with a Log::warning. Reusing the directory also needs no
     * .gitignore, chown or deploy step. Bundle covers already live here.
     */
    public const DIR = 'images/books';

    public function __construct(private ImageService $images)
    {
    }

    /**
     * Process one uploaded file into the three WebP variants and record it.
     *
     * @throws \RuntimeException with an admin-facing Arabic message
     */
    public function add(Book $book, UploadedFile $file): BookImage
    {
        if ($book->images()->count() >= self::MAX_IMAGES) {
            throw new \RuntimeException('بلغت الحد الأقصى: ' . self::MAX_IMAGES . ' صور إضافية.');
        }

        // uniqid() goes in the PREFIX, not the filename, because
        // ImageService::processLocalFile() builds the name as
        // {prefix}_{time()}_{mt_rand(100,999)}. Two files uploaded in the same
        // second collide roughly 1-in-900 per pair, and one would silently
        // overwrite the other. The 'gal{id}' prefix also makes gallery files
        // identifiable on disk among the covers.
        $path = $this->images->processLocalFile(
            $file->getRealPath(),
            self::DIR,
            'gal' . $book->id . '_' . uniqid()
        );

        if (!$path) {
            throw new \RuntimeException('فشلت معالجة الصورة — راجع storage/logs/laravel.log.');
        }

        // ImageService::saveLargeVariant() only Log::warning()s on failure, so
        // an unwritable large/ directory would produce a row whose srcset 800w
        // candidate 404s — invisible on a desktop test, broken on retina. Fail
        // loudly instead, and name the directory so the cause reads as
        // ownership rather than guesswork.
        foreach ($this->variantsOf($path) as $variant) {
            if (!is_file(public_path($variant))) {
                self::deleteFiles($path);

                throw new \RuntimeException(
                    'تعذّر إنشاء كل نسخ الصورة — تحقّق من صلاحيات الكتابة في ' . dirname($variant)
                );
            }
        }

        return $book->images()->create([
            'path'       => $path,
            'sort_order' => (int) $book->images()->max('sort_order') + 1,
        ]);
    }

    /**
     * Delete the row AND every on-disk variant.
     */
    public function delete(BookImage $image): void
    {
        self::deleteFiles($image->path);
        $image->delete();
    }

    /**
     * Apply a new display order. Every update is scoped THROUGH the relation,
     * so an id belonging to another product updates nothing.
     *
     * @param  array<int>  $orderedIds
     */
    public function reorder(Book $book, array $orderedIds): void
    {
        DB::transaction(function () use ($book, $orderedIds) {
            foreach (array_values($orderedIds) as $index => $id) {
                $book->images()->whereKey($id)->update(['sort_order' => $index + 1]);
            }
        });
    }

    /**
     * 'images/books/x.webp' + 'thumbs' => 'images/books/thumbs/x.webp'.
     *
     * dirname()-based rather than str_replace('images/books/', ...) so it keeps
     * working if DIR ever changes.
     */
    public static function variant(string $path, string $sub): string
    {
        return dirname($path) . '/' . $sub . '/' . basename($path);
    }

    /**
     * Base + thumbs/ + large/, in that order.
     *
     * @return array<string>
     */
    public static function variantsOf(string $path): array
    {
        return [$path, self::variant($path, 'thumbs'), self::variant($path, 'large')];
    }

    /**
     * Remove all three variants from disk.
     *
     * BookAdminService::processBookImage() unlinks only the base file when a
     * cover is replaced, orphaning the thumbs/ and large/ copies forever. That
     * bug is not repeated here. (Pointing the cover path at this helper would
     * fix it too, but that is a separate change.)
     */
    public static function deleteFiles(string $path): void
    {
        foreach (self::variantsOf($path) as $variant) {
            $full = public_path($variant);

            if (is_file($full) && !@unlink($full)) {
                Log::warning('BookGalleryService: could not unlink ' . $variant);
            }
        }
    }
}
