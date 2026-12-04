<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One book moved from an alias publisher onto its canonical row by a merge.
 *
 * Linking a duplicate publisher repoints books.publishing_house_id so that
 * every existing count, listing and filter keeps working. That loses which
 * book came from which row, so these rows are what let "unlink" put the books
 * back exactly where they were.
 */
class PublisherMerge extends Model
{
    protected $table = 'publisher_merges';

    // merged_at is set by the column default; there are no created_at/updated_at.
    public $timestamps = false;

    protected $fillable = ['book_id', 'from_publisher_id', 'to_publisher_id', 'merged_at'];

    protected $casts = [
        'merged_at' => 'datetime',
    ];

    public function book()
    {
        return $this->belongsTo(Book::class);
    }

    public function fromPublisher()
    {
        return $this->belongsTo(PublishingHouse::class, 'from_publisher_id');
    }

    public function toPublisher()
    {
        return $this->belongsTo(PublishingHouse::class, 'to_publisher_id');
    }
}
