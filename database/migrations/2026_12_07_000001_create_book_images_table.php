<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADDITIONAL product images. `books.image` stays the one primary cover
        // used by the cards, cart, checkout, orders, Open Graph, JSON-LD and
        // Meilisearch; nothing in this table feeds any of those, so none of
        // those ~25 call sites change.
        //
        // One table covers books, accessories AND bundles because all three are
        // rows in `books` (books.type = 'accessory', books.product_type =
        // 'bundle'), so no polymorphic relation is needed — bundle_items
        // already treats books.id the same way.
        //
        // `path` is relative to public/ with no leading slash, exactly like
        // books.image ('images/books/gal12_69a1b_1776780289_431.webp'). The
        // thumbs/ and large/ siblings are DERIVED with dirname() and are not
        // stored: BookGalleryService asserts all three variants are on disk
        // before it writes the row, so there is nothing to keep in sync and
        // BookImage needs no file_exists() probe when rendering.
        //
        // Note the FK cascade will not fire in practice: Book uses SoftDeletes
        // and nothing in app/ calls forceDelete(), so gallery rows and files
        // outlive a product delete. That is deliberate — it means a restored
        // product keeps its gallery, and it matches how covers already behave.
        // The cascade is kept for correctness on a future hard delete.
        Schema::create('book_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->string('path');
            // Arabic alt text for SEO. There is no editor in v1 (the admin panel
            // is upload/delete/reorder only) and the storefront falls back to
            // "<title> — صورة N"; shipping the column now avoids a second
            // migration when the editor lands.
            $table->string('alt')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            // The only read pattern: this product's images in display order.
            $table->index(['book_id', 'sort_order'], 'idx_book_images_book_sort');
            // One row per file. Makes a retried or double-submitted upload
            // impossible to half-apply, and is the second line of defence
            // against ImageService's time()+mt_rand() filename collisions.
            $table->unique('path', 'uq_book_images_path');

            // Deliberately NOT unique on (book_id, sort_order): reorder writes
            // positions one row at a time, so every intermediate state of a
            // swap would violate it. Duplicate sort_order is harmless because
            // Book::images() breaks ties on id.
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_images');
    }
};
