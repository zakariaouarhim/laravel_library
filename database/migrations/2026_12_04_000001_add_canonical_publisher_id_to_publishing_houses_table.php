<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publishing_houses', function (Blueprint $table) {
            // One real publishing house exists as several rows, because every
            // ingestion path mints publishers with firstOrCreate(['name' => …])
            // and the 2026-03 backfill created a row per distinct legacy
            // string. Example on production: "عصير الكتب",
            // "عصير الكتب للنشر", "عصير الكتب للنشر والتوزيع" and
            // "عصير الكتب للترجمة والنشر والتوزيع" are one house, 86 books.
            //
            // An alias row points at the canonical row; NULL = this row IS the
            // canonical publisher. Mirrors authors.canonical_author_id.
            $table->foreignId('canonical_publisher_id')
                ->nullable()
                ->after('slug')
                ->constrained('publishing_houses')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('publishing_houses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('canonical_publisher_id');
        });
    }
};
