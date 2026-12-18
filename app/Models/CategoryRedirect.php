<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The old address of a merged (deleted) category: see CategoryMergeService.
 */
class CategoryRedirect extends Model
{
    protected $fillable = ['old_slug', 'old_category_id', 'category_id', 'snapshot'];

    protected $casts = ['snapshot' => 'array'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * The category an old slug (or, when numeric, an old id) now leads to,
     * or null when it is not a merged category's address.
     */
    public static function targetFor(string $value): ?Category
    {
        $redirect = static::where('old_slug', $value)->first()
            ?? (ctype_digit($value) ? static::where('old_category_id', $value)->first() : null);

        return $redirect?->category;
    }
}
