<?php

namespace App\Models;

use App\Models\Traits\HasSlug;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Category extends Model
{
    use HasFactory, HasSlug;

    // Cached storefront category lists. They hold only categories with books
    // (scopeHasLiveBooks), so they are dropped whenever a category changes
    // (booted) or a book does (BookCache::forget).
    public const HEADER_NAV_CACHE_KEY     = 'header_nav_categories_v3';
    public const HOME_NAV_CACHE_KEY       = 'nav_categories_v2';
    public const SEARCH_SIDEBAR_CACHE_KEY = 'search_sidebar_categories';

    protected static function booted(): void
    {
        static::saved(fn () => self::forgetStorefrontCaches());
        static::deleted(fn () => self::forgetStorefrontCaches());
    }

    public static function forgetStorefrontCaches(): void
    {
        Cache::forget(self::HEADER_NAV_CACHE_KEY);
        Cache::forget(self::HOME_NAV_CACHE_KEY);
        Cache::forget(self::SEARCH_SIDEBAR_CACHE_KEY);
    }

    /**
     * Categories the store shows: the category or one of its children holds
     * an active, non-bundle book (what its page lists). Empty ones stay in the
     * admin and come back by themselves once a book is added to them.
     */
    public function scopeHasLiveBooks($query)
    {
        $live = fn ($q) => $q->active()->standardOnly();

        return $query->where(fn ($q) => $q->whereHas('books', $live)->orWhereHas('children.books', $live));
    }

    protected function getSlugSource(): string
    {
        return (string) $this->name;
    }

    protected $fillable = [
        'name', 'slug', 'meta_title', 'meta_description', 'editorial_content',
        'parent_id', 'language', 'categorie_icon', 'categorie_image',
    ];

    /**
     * Render editorial_content (admin-provided plain text) as safe paragraphs.
     * Splits on blank lines and HTML-escapes each chunk before wrapping in <p>.
     */
    public function getEditorialContentHtmlAttribute(): string
    {
        if (empty($this->editorial_content)) {
            return '';
        }
        return collect(preg_split('/\R\s*\R/', trim($this->editorial_content)))
            ->filter()
            ->map(fn ($para) => '<p>' . e(trim($para)) . '</p>')
            ->implode("\n");
    }
     // Parent category has many children
    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id', 'id');
    }
    //category images
    public function scopeWithImages($query)
    {
        return $query->whereNotNull('categorie_image');
    }
    //category icons
    public function scopeWithIcons($query)
    {
        return $query->whereNotNull('categorie_icon');
    }
    // Child category belongs to a parent
    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }
    // Relationship with Books (many-to-many via pivot)
    public function books()
    {
        return $this->belongsToMany(Book::class, 'book_category')
                    ->withPivot('is_primary')
                    ->withTimestamps();
    }
    // Get all descendant categories (children, grandchildren, etc.)
    public function descendants()
    {
        return $this->children()->with('descendants');
    }

    public function interestedUsers()
    {
        return $this->hasMany(UserCategoryInterest::class);
    }

    // Get all books including from child categories (via pivot)
    public function allBooks()
    {
        $allCategoryIds = array_merge([$this->id], $this->children->pluck('id')->toArray());

        return Book::whereHas('categories', fn($q) => $q->whereIn('book_category.category_id', $allCategoryIds));
    }
}