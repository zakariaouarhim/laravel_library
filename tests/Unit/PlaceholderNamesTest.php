<?php

namespace Tests\Unit;

use App\Http\Controllers\AdminBookController;
use App\Http\Requests\Admin\UpdateBookRequest;
use App\Models\Book;
use App\Services\BookAdminService;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * "Unknown Author" / "Unknown Publisher" are what a book without an author or
 * publisher shows, not names: the admin edit form must not be filled with
 * them, and saving them must not create an author or publisher. Nothing is
 * written; the endpoint test reads the dev database.
 */
class PlaceholderNamesTest extends TestCase
{
    public function test_the_publisher_placeholder_means_no_publisher(): void
    {
        $service = app(BookAdminService::class);

        // Each returns before any query: nothing is looked up or created.
        foreach ([Book::UNKNOWN_PUBLISHER, ' unknown publisher ', '', null] as $name) {
            $this->assertNull($service->findOrCreatePublishingHouse($name));
        }
    }

    public function test_the_author_placeholder_is_refused_on_edit(): void
    {
        $rule = (new UpdateBookRequest())->rules()['author'];
        $fails = fn(string $author) => Validator::make(['author' => $author], ['author' => $rule])->fails();

        $this->assertTrue($fails(Book::UNKNOWN_AUTHOR));
        $this->assertFalse($fails('نجيب محفوظ'));
    }

    public function test_the_edit_form_gets_the_real_names_or_none(): void
    {
        $controller = app(AdminBookController::class);
        $data = fn(Book $book) => $controller->getProductById($book->id)->getData(true)['data'];

        $withBoth = Book::whereNotNull('author_id')->whereNotNull('publishing_house_id')
            ->whereHas('primaryAuthor')->whereHas('publishingHouse')->first();
        $noAuthor = Book::whereNull('author_id')->first();
        $noPublisher = Book::whereNull('publishing_house_id')->first();
        if (!$withBoth || !$noAuthor || !$noPublisher) {
            $this->markTestSkipped('The dev database lacks a book of each kind.');
        }

        $row = $data($withBoth);
        $this->assertSame($withBoth->primaryAuthor->name, $row['author_name']);
        $this->assertSame($withBoth->publishingHouse->name, $row['publishing_house_name']);

        $this->assertNull($data($noAuthor)['author_name']);
        $this->assertNull($data($noPublisher)['publishing_house_name']);
    }
}
