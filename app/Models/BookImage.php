<?php

namespace App\Models;

use App\Services\BookGalleryService;
use Illuminate\Database\Eloquent\Model;

/**
 * One additional product image. `books.image` remains the single primary cover;
 * rows here are extras shown as a thumbnail strip on the product page.
 *
 * Covers books, accessories and bundles alike — all three are rows in `books`.
 */
class BookImage extends Model
{
    protected $fillable = ['path', 'alt', 'sort_order'];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function book()
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * The 150px variant's path, relative to public/.
     *
     * Derived with NO filesystem probe — unlike Book::getThumbnailAttribute(),
     * which has to file_exists() because legacy covers predate the thumbs/large
     * pipeline and may have no variants at all. Every book_images row is
     * written by BookGalleryService::add(), which asserts all three variants
     * are on disk before inserting, so here "the row exists" already implies
     * "the files exist". That saves two stat() calls per image per render.
     */
    public function getThumbPathAttribute(): string
    {
        return BookGalleryService::variant($this->path, 'thumbs');
    }

    /**
     * The 800px retina variant's path, relative to public/. Same reasoning as
     * getThumbPathAttribute().
     */
    public function getLargePathAttribute(): string
    {
        return BookGalleryService::variant($this->path, 'large');
    }
}
