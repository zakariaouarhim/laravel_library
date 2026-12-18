<?php

namespace Tests\Unit;

use App\Models\Author;
use App\Models\Book;
use App\Models\PublishingHouse;
use App\Models\Series;
use App\Services\Seo\SchemaBuilder;
use Tests\TestCase;

/**
 * How the structured data ties a book to its author, publisher and series
 * pages, on unsaved models: no database rows are read or written (slugs make
 * the URLs, roots and series are set as relations).
 */
class SchemaBuilderTest extends TestCase
{
    private SchemaBuilder $schema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schema = new SchemaBuilder();
    }

    private function author(int $id, string $name, string $status = 'active', ?Author $root = null): Author
    {
        $a = new Author(['name' => $name]);
        $a->id     = $id;
        $a->slug   = "a{$id}";
        $a->status = $status;
        $a->canonical_author_id = $root?->id;
        $a->setRelation('canonical', $root);

        return $a;
    }

    private function publisher(int $id, string $name, string $status = 'active', ?PublishingHouse $root = null): PublishingHouse
    {
        $p = new PublishingHouse(['name' => $name]);
        $p->id     = $id;
        $p->slug   = "p{$id}";
        $p->status = $status;
        $p->canonical_publisher_id = $root?->id;
        $p->setRelation('canonical', $root);

        return $p;
    }

    private function series(int $id, string $name, ?Author $author = null): Series
    {
        $s = new Series(['name' => $name]);
        $s->id   = $id;
        $s->slug = "s{$id}";
        $s->setRelation('author', $author);

        return $s;
    }

    private function book(?Author $author, ?PublishingHouse $publisher, ?Series $series = null, string $type = 'standard'): Book
    {
        $b = new Book(['title' => 'أرض زيكولا', 'price' => 80, 'language' => 'arabic']);
        $b->id           = 733;
        $b->slug         = 'b733';
        $b->product_type = $type;
        $b->setRelation('primaryAuthor', $author);
        $b->setRelation('publishingHouse', $publisher);
        $b->setRelation('series', $series);

        return $b;
    }

    public function test_book_links_its_author_publisher_and_series_pages(): void
    {
        $author    = $this->author(1, 'عمرو عبد الحميد');
        $publisher = $this->publisher(2, 'عصير الكتب');
        $series    = $this->series(3, 'سلسلة أرض زيكولا', $author);

        $ld = $this->schema->forBook($this->book($author, $publisher, $series));

        $authorUrl = route('author.show', $author);
        $this->assertSame([
            '@type' => 'Person',
            '@id'   => "{$authorUrl}#person",
            'name'  => 'عمرو عبد الحميد',
            'url'   => $authorUrl,
        ], $ld['author']);

        $publisherUrl = route('publisher.show', $publisher);
        $this->assertSame([
            '@type' => 'Organization',
            '@id'   => "{$publisherUrl}#organization",
            'name'  => 'عصير الكتب',
            'url'   => $publisherUrl,
        ], $ld['publisher']);

        $seriesUrl = route('series.show', $series);
        $this->assertSame([
            '@type' => 'BookSeries',
            '@id'   => "{$seriesUrl}#series",
            'name'  => 'سلسلة أرض زيكولا',
            'url'   => $seriesUrl,
        ], $ld['isPartOf']);

        $this->assertSame(['@type' => 'Brand', 'name' => 'عصير الكتب'], $ld['brand']);
    }

    public function test_each_page_carries_the_id_the_book_points_at(): void
    {
        $author    = $this->author(1, 'عمرو عبد الحميد');
        $publisher = $this->publisher(2, 'عصير الكتب');
        $series    = $this->series(3, 'سلسلة أرض زيكولا', $author);

        $ld = $this->schema->forBook($this->book($author, $publisher, $series));

        $this->assertSame($ld['author']['@id'], $this->schema->forAuthor($author)['@id']);
        $this->assertSame($ld['publisher']['@id'], $this->schema->forPublisher($publisher)['@id']);

        $seriesLd = $this->schema->forSeries($series, collect());
        $this->assertSame($ld['isPartOf']['@id'], $seriesLd['@id']);
        // The series' author is linked the same way as the book's.
        $this->assertSame($ld['author'], $seriesLd['author']);
    }

    public function test_merged_author_keeps_its_credited_name_and_links_the_root_page(): void
    {
        $root  = $this->author(10, 'Amr Abdel Hamid');
        $alias = $this->author(11, 'عمرو عبد الحميد', 'active', $root);

        $author = $this->schema->forBook($this->book($alias, null))['author'];

        // The name the book page shows, the page its link 301s to.
        $this->assertSame('عمرو عبد الحميد', $author['name']);
        $this->assertSame(route('author.show', $root), $author['url']);
        $this->assertSame($this->schema->forAuthor($root)['@id'], $author['@id']);
    }

    public function test_author_link_follows_the_author_page_rules(): void
    {
        // Root inactive: the alias page shows standalone (no redirect).
        $alias = $this->author(11, 'عمرو', 'active', $this->author(10, 'Amr', 'inactive'));
        $this->assertSame(route('author.show', $alias), $this->schema->forBook($this->book($alias, null))['author']['url']);

        // Inactive author: its page 404s, so the name only.
        $inactive = $this->author(12, 'كاتب', 'inactive');
        $this->assertSame(['@type' => 'Person', 'name' => 'كاتب'], $this->schema->forBook($this->book($inactive, null))['author']);

        // Inactive alias: 404s before any redirect, so the name only.
        $inactiveAlias = $this->author(13, 'كاتب آخر', 'inactive', $this->author(10, 'Amr'));
        $this->assertArrayNotHasKey('url', $this->schema->forBook($this->book($inactiveAlias, null))['author']);
    }

    public function test_publisher_link_follows_the_publisher_page_rules(): void
    {
        $root = $this->publisher(20, 'دار الشروق');

        // Alias (even an inactive one) 301s to an active root.
        foreach (['active', 'inactive'] as $status) {
            $alias = $this->publisher(21, 'الشروق', $status, $root);
            $publisher = $this->schema->forBook($this->book(null, $alias))['publisher'];
            $this->assertSame('الشروق', $publisher['name']);
            $this->assertSame(route('publisher.show', $root), $publisher['url']);
        }

        // Alias of an inactive root shows its own page.
        $alias = $this->publisher(22, 'الشروق', 'active', $this->publisher(23, 'دار الشروق', 'inactive'));
        $this->assertSame(route('publisher.show', $alias), $this->schema->forBook($this->book(null, $alias))['publisher']['url']);

        // Inactive house: the name only.
        $inactive = $this->publisher(24, 'دار مغلقة', 'inactive');
        $this->assertSame(['@type' => 'Organization', 'name' => 'دار مغلقة'], $this->schema->forBook($this->book(null, $inactive))['publisher']);
    }

    public function test_no_record_means_no_author_publisher_or_brand(): void
    {
        $ld = $this->schema->forBook($this->book(null, null));

        // Not the accessors' "Unknown Author" / "Unknown Publisher".
        $this->assertArrayNotHasKey('author', $ld);
        $this->assertArrayNotHasKey('publisher', $ld);
        $this->assertArrayNotHasKey('brand', $ld);
        $this->assertArrayNotHasKey('isPartOf', $ld);
        $this->assertStringNotContainsString('Unknown', json_encode($ld));
    }

    public function test_a_bundle_is_not_part_of_its_series(): void
    {
        $series = $this->series(3, 'سلسلة أرض زيكولا');

        $this->assertArrayNotHasKey('isPartOf', $this->schema->forBook($this->book(null, null, $series, 'bundle')));
        $this->assertArrayHasKey('isPartOf', $this->schema->forBook($this->book(null, null, $series)));
    }

    public function test_an_accessory_is_a_plain_product(): void
    {
        // Even with every book field filled in.
        $lamp = $this->book($this->author(1, 'كاتب'), $this->publisher(2, 'دار'), $this->series(3, 'سلسلة'));
        $lamp->forceFill(['title' => 'مصباح قراءة', 'type' => 'accessory', 'isbn' => '9789776382398', 'page_num' => 10]);

        $ld = $this->schema->forBook($lamp);

        $this->assertSame('Product', $ld['@type']);
        foreach (['isbn', 'inLanguage', 'numberOfPages', 'author', 'publisher', 'isPartOf'] as $bookOnly) {
            $this->assertArrayNotHasKey($bookOnly, $ld);
        }
        $this->assertSame('مصباح قراءة', $ld['name']);
        $this->assertSame(route('moredetail2.page', $lamp), $ld['url']);
        $this->assertSame('Offer', $ld['offers']['@type']);

        // A book keeps both types and its book properties.
        $book = $this->book(null, null);
        $book->forceFill(['type' => 'book', 'isbn' => '9789776382398', 'page_num' => 10]);
        $ld = $this->schema->forBook($book);
        $this->assertSame(['Book', 'Product'], $ld['@type']);
        $this->assertSame('ar', $ld['inLanguage']);
        $this->assertSame('9789776382398', $ld['isbn']);
        $this->assertSame(10, $ld['numberOfPages']);
    }

    public function test_named_item_list_is_a_standalone_block(): void
    {
        $list = $this->schema->forItemList(collect([$this->book(null, null)]), 13, 'كتب عمرو عبد الحميد');

        $this->assertSame('https://schema.org', $list['@context']);
        $this->assertSame('كتب عمرو عبد الحميد', $list['name']);
        $this->assertSame(13, $list['itemListElement'][0]['position']);
    }
}
