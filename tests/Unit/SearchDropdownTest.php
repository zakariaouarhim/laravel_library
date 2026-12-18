<?php

namespace Tests\Unit;

use App\Models\Author;
use App\Models\Book;
use App\Models\PublishingHouse;
use App\Services\BookSearchService;
use Tests\TestCase;

/**
 * What the header search suggestions receive for each item, on unsaved
 * models: no database rows are read or written (the author and publisher
 * are set as relations, as search() eager-loads them).
 */
class SearchDropdownTest extends TestCase
{
    private function item(?Author $author, ?PublishingHouse $publisher): Book
    {
        $book = new Book();
        $book->id    = 1;
        $book->slug  = 'item';
        $book->title = 'مصباح قراءة';
        $book->price = 99;
        $book->setRelation('primaryAuthor', $author);
        $book->setRelation('publishingHouse', $publisher);

        return $book;
    }

    private function row(Book $book): array
    {
        return app(BookSearchService::class)->formatForDropdown([$book])[0];
    }

    public function test_an_item_without_author_or_publisher_sends_neither(): void
    {
        $row = $this->row($this->item(null, null));

        $this->assertNull($row['author_name']);
        $this->assertNull($row['publishing_house_name']);
        $this->assertStringNotContainsString('Unknown', json_encode($row));
    }

    public function test_a_book_sends_its_author_and_publisher_names(): void
    {
        $author = new Author(['name' => 'أحمد خالد توفيق']);
        $publisher = new PublishingHouse(['name' => 'عصير الكتب']);

        $row = $this->row($this->item($author, $publisher));

        $this->assertSame('أحمد خالد توفيق', $row['author_name']);
        $this->assertSame('عصير الكتب', $row['publishing_house_name']);
    }
}
