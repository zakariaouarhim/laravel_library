<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\StoreBookImagesRequest;
use App\Models\Book;
use App\Models\BookImage;
use App\Services\BookGalleryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Admin AJAX for the product gallery — the ADDITIONAL images beyond
 * `books.image`, which stays the single primary cover.
 *
 * One controller serves all three admin screens (books, accessories, bundles)
 * because all three kinds are rows in `books`. Hence the kind-neutral
 * /admin/product-images route prefix.
 *
 * Its own class rather than more methods on AdminBookController, which is
 * already ~800 lines and books-only.
 *
 * NOTE on the route parameter: it is {product}, never {book}. RouteServiceProvider
 * binds `book` slug-first (a slug can legitimately be all digits), so a numeric
 * id would be shadowed by any product slugged the same — silently editing the
 * wrong product's gallery. {product} has no bind, so implicit binding resolves
 * by id.
 */
class AdminBookImageController extends Controller
{
    public function __construct(private BookGalleryService $gallery)
    {
    }

    public function index(Book $product): JsonResponse
    {
        return $this->payload($product);
    }

    public function store(StoreBookImagesRequest $request, Book $product): JsonResponse
    {
        $added  = 0;
        $errors = [];

        foreach ($request->file('images', []) as $file) {
            try {
                $this->gallery->add($product, $file);
                $added++;
            } catch (\Throwable $e) {
                // A step that can fail without blocking the operation has to
                // reach the response, not just the log — otherwise the admin is
                // told "saved" and only finds out when a customer doesn't see
                // the image.
                Log::error("Gallery upload failed for product {$product->id}: " . $e->getMessage());
                $errors[] = $e->getMessage();
            }
        }

        return $this->payload($product, [
            'success' => $errors === [],
            'added'   => $added,
            'message' => $errors ? implode(' / ', array_unique($errors)) : null,
        ], $errors ? 422 : 200);
    }

    public function destroy(Book $product, BookImage $image): JsonResponse
    {
        abort_unless($image->book_id === $product->id, 404);

        $this->gallery->delete($image);

        return $this->payload($product);
    }

    public function reorder(Request $request, Book $product): JsonResponse
    {
        $data = $request->validate([
            'order'   => 'required|array|min:1|max:' . BookGalleryService::MAX_IMAGES,
            'order.*' => 'required|integer',
        ]);

        $ids   = array_map('intval', $data['order']);
        $owned = $product->images()->pluck('id')->all();

        // The payload must be exactly this product's images, no more and no
        // fewer. A plain 'exists:book_images,id' rule would happily accept
        // another product's rows.
        abort_if(
            count($ids) !== count($owned) || array_diff($ids, $owned) !== [],
            422,
            'ترتيب غير صالح'
        );

        $this->gallery->reorder($product, $ids);

        return $this->payload($product);
    }

    /**
     * One response shape for all four actions: the complete, ordered list. The
     * panel then has a single render path that cannot drift from the database.
     *
     * Uses images()->get() — a fresh query — rather than the ->images relation,
     * so the list is correct after a create or delete in the same request
     * without needing refresh().
     */
    private function payload(Book $product, array $extra = [], int $status = 200): JsonResponse
    {
        $images = $product->images()->get()->map(fn (BookImage $image) => [
            'id'         => $image->id,
            'url'        => asset($image->path),
            'thumb_url'  => asset($image->thumb_path),
            'sort_order' => $image->sort_order,
        ])->all();

        return response()->json(array_merge([
            'success' => true,
            'max'     => BookGalleryService::MAX_IMAGES,
            'images'  => $images,
        ], array_filter($extra, fn ($value) => $value !== null)), $status);
    }
}
