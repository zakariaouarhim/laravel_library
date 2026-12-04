<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Audit trail for publisher merges, which is what makes unlinking
        // exact. Linking an alias MOVES its books onto the canonical row
        // (books.publishing_house_id is repointed) so that every existing
        // count, listing and filter keeps working without alias resolution.
        // That move destroys the information about which book came from which
        // row, so without this table the "unlink" button could not restore the
        // previous state and a mis-merge of 86 books would be unrecoverable.
        Schema::create('publisher_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            // Where the book came from (the alias) and where it went (the
            // canonical). Both cascade: if either publisher row is hard
            // deleted the audit row is meaningless.
            $table->foreignId('from_publisher_id')->constrained('publishing_houses')->cascadeOnDelete();
            $table->foreignId('to_publisher_id')->constrained('publishing_houses')->cascadeOnDelete();
            $table->timestamp('merged_at')->useCurrent();

            // Unlink reads by (from, to); nothing reads by book_id alone.
            $table->index(['from_publisher_id', 'to_publisher_id'], 'idx_publisher_merges_from_to');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publisher_merges');
    }
};
