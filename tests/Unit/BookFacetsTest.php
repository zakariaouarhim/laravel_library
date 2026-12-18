<?php

namespace Tests\Unit;

use App\Models\Book;
use App\Models\PublishingHouse;
use App\Services\BookSearchService;
use Tests\TestCase;

/**
 * The filter counts on the category and search pages. Reads the dev database
 * (no writes): the counts must equal a plain count of the same books.
 */
class BookFacetsTest extends TestCase
{
    public function test_publisher_and_language_counts_match_the_books(): void
    {
        // Books with a publisher (few in dev) and without one.
        $standard = fn() => Book::where('product_type', 'standard')->orderBy('id');
        $ids = $standard()->whereNotNull('publishing_house_id')->limit(40)->pluck('id')
            ->merge($standard()->whereNull('publishing_house_id')->limit(40)->pluck('id'));
        if ($ids->isEmpty()) {
            $this->markTestSkipped('No books in the dev database.');
        }

        // Sorted, as the category page's query is: the counts must not trip
        // over the ORDER BY, nor change the caller's query.
        $query = Book::whereIn('id', $ids)->orderByDesc('price');
        $sql   = $query->toSql();
        $books = (clone $query)->get();
        $service = app(BookSearchService::class);

        $publishers = $service->publisherCounts($query);
        $active     = PublishingHouse::active()->pluck('id')->all();
        $expected   = $books->whereNotNull('publishing_house_id')
            ->filter(fn($b) => in_array($b->publishing_house_id, $active))
            ->countBy('publishing_house_id');

        $this->assertNotEmpty($expected, 'the dev books include some with a publisher');
        $this->assertEquals(
            $expected->sortKeys()->all(),
            $publishers->mapWithKeys(fn($p) => [$p->id => $p->books_count])->sortKeys()->all()
        );
        $counts = $publishers->pluck('books_count')->all();
        $sorted = $counts;
        rsort($sorted);
        $this->assertSame($sorted, $counts, 'most books first');

        $languages = $service->languageCounts($query);
        $this->assertSame(
            collect(Book::LANGUAGES)->intersect(array_keys($languages))->values()->all(),
            array_keys($languages),
            'in Book::LANGUAGES order'
        );
        $this->assertEquals(
            $books->whereIn('language', Book::LANGUAGES)->countBy('language')->sortKeys()->all(),
            collect($languages)->sortKeys()->all()
        );

        $this->assertSame($sql, $query->toSql());
    }
}
