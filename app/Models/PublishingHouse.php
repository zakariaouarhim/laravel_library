<?php

namespace App\Models;

use App\Models\Traits\HasSlug;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PublishingHouse extends Model
{
    use HasFactory, HasSlug, SoftDeletes;

    protected function getSlugSource(): string
    {
        return (string) $this->name;
    }

    protected $fillable = [
        'name',
        'slug',
        'meta_title',
        'meta_description',
        'address',
        'phone',
        'email',
        'website',
        'founded_year',
        'country',
        'description',
        'logo',
        'api_source',
        'api_id',
        'api_last_updated',
        'status'
    ];

    protected $casts = [
        'founded_year' => 'integer',
        'api_last_updated' => 'datetime',
    ];

    // One-to-many relationship with books
    public function books()
    {
        return $this->hasMany(Book::class, 'publishing_house_id');
    }

    // ---- Canonical-publisher grouping (one house, several name spellings) ----
    // An "alias" row carries canonical_publisher_id pointing at the canonical
    // row. Links are always flat (alias -> root, never chains) - enforced in
    // AdminPublishingHouseController::linkCanonical().
    //
    // Unlike authors, linking also MOVES the alias's books onto the canonical
    // row, so there is no aliasBooks() here: books() already returns the whole
    // group. The alias row is deliberately kept (not soft-deleted) because
    // publishing_houses.name is UNIQUE and that uniqueness applies to trashed
    // rows too - a trashed alias would make the next
    // firstOrCreate(['name' => ...]) in the importers INSERT and hit a
    // duplicate-key error, and would 404 its old URL instead of 301ing it.

    public function canonical()
    {
        return $this->belongsTo(PublishingHouse::class, 'canonical_publisher_id');
    }

    public function aliases()
    {
        return $this->hasMany(PublishingHouse::class, 'canonical_publisher_id');
    }

    public function isAlias(): bool
    {
        return $this->canonical_publisher_id !== null;
    }

    /** Books moved onto this row by a merge, newest first. Drives unlink. */
    public function merges()
    {
        return $this->hasMany(PublisherMerge::class, 'to_publisher_id');
    }

    public function scopeCanonicalOnly($query)
    {
        return $query->whereNull('canonical_publisher_id');
    }

    /**
     * The group's canonical row; degrades to $this when the canonical row is
     * soft-deleted or missing, so an alias page can still render standalone
     * instead of redirecting into a 404.
     */
    public function groupRoot(): PublishingHouse
    {
        if ($this->canonical_publisher_id === null) {
            return $this;
        }

        return $this->canonical ?? $this;
    }

    /**
     * The house whose page a link to this row lands on, or null when the
     * link would 404. Mirrors PublisherController::publicShow: an alias 301s
     * to its root when the root is active, otherwise the row shows its own
     * page if it is active. Structured data links here, so it never points
     * at a redirect or a 404.
     */
    public function publicPage(): ?PublishingHouse
    {
        if ($this->trashed()) {
            return null;
        }

        if ($this->isAlias() && $this->canonical?->status === 'active') {
            return $this->canonical;
        }

        return $this->status === 'active' ? $this : null;
    }

    /** The other names this house is known by (its alias rows' names). */
    public function aliasNames()
    {
        $root = $this->groupRoot();

        return $root->aliases()
            ->orderBy('name')
            ->pluck('name')
            ->reject(fn ($name) => $name === $this->name)
            ->values();
    }

    /**
     * The canonical row's id for any publisher id - identity when the id is
     * not an alias, null when the id is null.
     *
     * This is what keeps a merge from silently undoing itself: ten ingestion
     * paths resolve a publisher by name and then assign whatever id they get
     * back, which after a merge is still the ALIAS row. Book's
     * publishing_house_id mutator routes every one of them through here.
     */
    public static function resolveCanonicalId($id): ?int
    {
        if (empty($id)) {
            return null;
        }

        // withTrashed: a soft-deleted alias must still resolve, or its books
        // would be assigned straight back to the row we merged away from.
        $canonical = static::withTrashed()
            ->whereKey($id)
            ->value('canonical_publisher_id');

        return $canonical ? (int) $canonical : (int) $id;
    }

    // Scope for active publishing houses
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    // Scope by country
    public function scopeByCountry($query, $country)
    {
        return $query->where('country', $country);
    }

    // Get years in business
    public function getYearsInBusinessAttribute()
    {
        if (!$this->founded_year) {
            return null;
        }
        return now()->year - $this->founded_year;
    }

}
