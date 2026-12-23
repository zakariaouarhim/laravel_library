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
     * The intro text (editorial_content, plain text the admin writes) as
     * paragraphs, split on blank lines. The category page shows the first
     * above the books and the rest below them, on page 1 only; Blade escapes
     * them, so no markup the admin types reaches the page.
     *
     * @return string[]
     */
    public function editorialParagraphs(): array
    {
        return collect(preg_split('/\R\s*\R/u', trim((string) $this->editorial_content)))
            ->map(fn ($paragraph) => trim((string) $paragraph))
            ->filter(fn ($paragraph) => $paragraph !== '')
            ->values()
            ->all();
    }

    /** Root names of the foreign-language trees (ids differ between environments). */
    private const LANGUAGE_ROOTS = ['english books' => 'english', 'french' => 'french'];

    /**
     * Which foreign-language tree the category sits in: 'english' under
     * English Books, 'french' under French, null for the Arabic ones. The
     * page title and description (MetaBuilder) and the intro's language
     * follow it.
     */
    public function languageTree(): ?string
    {
        $root  = $this;
        $depth = 0;
        while ($root->parent_id && $root->parent && $depth++ < 10) {
            $root = $root->parent;
        }

        $name = mb_strtolower(trim(preg_replace(['/\p{Cf}/u', '/\s+/u'], ['', ' '], (string) $root->name)));

        return self::LANGUAGE_ROOTS[$name] ?? null;
    }

    /**
     * The intro's language for its lang attribute: 'en' or 'fr' when the
     * category sits in the English or French tree and the text has no Arabic
     * letters (so it reads left to right), null when it is in the page's
     * Arabic.
     */
    public function introLanguage(): ?string
    {
        if (preg_match('/\p{Arabic}/u', (string) $this->editorial_content)) {
            return null;
        }

        return ['english' => 'en', 'french' => 'fr'][$this->languageTree()] ?? null;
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