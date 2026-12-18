<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A merged category is deleted once its books have moved (see
        // CategoryMergeService); its old address lives on here so the store
        // answers it with a 301 to the category that took its books, instead
        // of a 404.
        Schema::create('category_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('old_slug', 255)->nullable()->unique();
            // Legacy /categories/{id} links and /تصنيف/{id}.
            $table->unsignedBigInteger('old_category_id')->nullable()->index();
            // Where the old address leads now. A later merge of this category
            // re-points the row, so a redirect is always one hop. Cascade: if
            // the category itself is deleted, its old addresses go with it.
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            // Audit trail, as publisher_merges is for publishers: the deleted
            // row and its book links at merge time, which is what makes an
            // exact undo possible.
            $table->json('snapshot')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_redirects');
    }
};
