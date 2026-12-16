<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // `url` holds route('moredetail2.page', $book): the Arabic slug is
        // percent-encoded, so every letter costs 6 bytes. On 2026-12-16, 73 of
        // the 1,357 book URLs were over the 191 of Schema::defaultStringLength,
        // the longest 391. Each of those insert attempts threw "Data too long
        // for column 'url'", which 500'd the admin's product save and stopped
        // the restock e-mails to the remaining subscribers. Slugs have no
        // length cap and nothing indexes this column, so TEXT, not a bigger
        // varchar.
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->text('url')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Fails (strict mode) instead of truncating if a longer url is stored.
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->string('url')->nullable()->change();
        });
    }
};
