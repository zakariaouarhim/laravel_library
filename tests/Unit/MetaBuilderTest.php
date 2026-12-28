<?php

namespace Tests\Unit;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\PublishingHouse;
use App\Services\Seo\MetaBuilder;
use Tests\TestCase;

/**
 * Generated titles and descriptions, on unsaved models: no database rows are
 * read or written (slugs make the URLs, parents are set as relations).
 */
class MetaBuilderTest extends TestCase
{
    private MetaBuilder $meta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->meta = new MetaBuilder();
    }

    private function category(int $id, string $name, ?Category $parent = null): Category
    {
        $c = new Category(['name' => $name, 'parent_id' => $parent?->id]);
        $c->id   = $id;
        $c->slug = "c{$id}";
        $c->setRelation('parent', $parent);

        return $c;
    }

    private function books(string ...$titles)
    {
        return collect($titles)->map(fn ($t) => new Book(['title' => $t]));
    }

    public function test_arabic_category_gets_kutub_and_morocco(): void
    {
        $seo = $this->meta->forCategory($this->category(5, 'فلسفة'), 31, $this->books('أ', 'ب', 'ج', 'د'));

        $this->assertSame('كتب فلسفة في المغرب - مكتبة الفقراء', $seo['title']);
        $this->assertSame('كتب فلسفة في مكتبة الفقراء: 31 كتابًا بأسعار مناسبة مع التوصيل داخل المغرب، منها «أ» و«ب» و«ج».', $seo['description']);
    }

    public function test_self_describing_and_moroccan_names(): void
    {
        $this->assertSame('روايات في المغرب - مكتبة الفقراء', $this->meta->forCategory($this->category(1, 'روايات'), 449)['title']);
        $this->assertSame('أدب مغربي - مكتبة الفقراء', $this->meta->forCategory($this->category(2, 'أدب مغربي'), 15)['title']);
        // Trailing space in the admin name does not reach the title.
        $this->assertSame('كتب رعب وغموض في المغرب - مكتبة الفقراء', $this->meta->forCategory($this->category(3, 'رعب وغموض '), 61)['title']);
    }

    public function test_english_and_french_trees(): void
    {
        $english = $this->category(9, 'English Books');
        $french  = $this->category(79, 'French');

        $this->assertSame('English Books in Morocco - مكتبة الفقراء', $this->meta->forCategory($english, 356)['title']);
        $this->assertSame('Livres en français au Maroc - مكتبة الفقراء', $this->meta->forCategory($french, 89)['title']);

        $romance = $this->meta->forCategory($this->category(376, 'Romance', $english), 95, $this->books('Ugly Love', 'Verity', 'Twisted Love', 'Icebreaker'));
        $this->assertSame('Romance: English Books in Morocco - مكتبة الفقراء', $romance['title']);
        $this->assertSame('Romance: 95 books in English at alfokara.com, delivered in Morocco, including “Ugly Love”, “Verity” and “Twisted Love”.', $romance['description']);

        $roman = $this->meta->forCategory($this->category(386, 'roman', $french), 33, $this->books('Le Petit Prince', 'La Peste'));
        $this->assertSame('Roman : livres en français au Maroc - مكتبة الفقراء', $roman['title']);
        $this->assertSame('Roman : 33 livres en français sur alfokara.com, livrés au Maroc, dont « Le Petit Prince » et « La Peste ».', $roman['description']);
    }

    public function test_listing_all_books_and_a_single_book(): void
    {
        $two = $this->meta->forCategory($this->category(6, 'جغرافيا'), 2, $this->books('أ', 'ب'));
        $this->assertSame('كتب جغرافيا في مكتبة الفقراء: كتابان بأسعار مناسبة مع التوصيل داخل المغرب، هما «أ» و«ب».', $two['description']);

        $one = $this->meta->forCategory($this->category(7, 'تحفيز'), 1, $this->books('أ'));
        $this->assertSame('كتب تحفيز في مكتبة الفقراء: كتاب واحد بسعر مناسب مع التوصيل داخل المغرب، هو «أ».', $one['description']);
    }

    public function test_long_titles_are_dropped_not_cut(): void
    {
        $long = str_repeat('عنوان طويل جدا ', 6);
        $seo  = $this->meta->forCategory($this->category(8, 'روايات'), 449, $this->books($long, 'قصير'));

        $this->assertLessThanOrEqual(160, mb_strlen($seo['description']));
        $this->assertSame('روايات في مكتبة الفقراء: 449 كتابًا بأسعار مناسبة مع التوصيل داخل المغرب.', $seo['description']);
    }

    public function test_admin_text_wins(): void
    {
        $c = $this->category(10, 'روايات');
        $c->meta_title       = 'عنوان من الإدارة';
        $c->meta_description = 'وصف من الإدارة';

        $seo = $this->meta->forCategory($c, 449);
        $this->assertSame('عنوان من الإدارة', $seo['title']);
        $this->assertSame('وصف من الإدارة', $seo['description']);
    }

    public function test_the_intro_text_does_not_replace_the_generated_description(): void
    {
        $c = $this->category(12, 'فلسفة');
        $c->editorial_content = "نبذة عن القسم تظهر في الصفحة.\n\nفقرة ثانية.";

        $this->assertSame(
            'كتب فلسفة في مكتبة الفقراء: 31 كتابًا بأسعار مناسبة مع التوصيل داخل المغرب، منها «أ» و«ب» و«ج».',
            $this->meta->forCategory($c, 31, $this->books('أ', 'ب', 'ج', 'د'))['description']
        );
    }

    public function test_page_two_onwards_has_its_number_and_its_own_canonical(): void
    {
        $novels = $this->category(1, 'روايات');
        $first  = $this->meta->forCategory($novels, 449, null, 1);
        $second = $this->meta->forCategory($novels, 449, null, 2);

        $this->assertSame('روايات في المغرب - مكتبة الفقراء', $first['title']);
        $this->assertSame(route('by-category', $novels), $first['canonical']);
        $this->assertSame('روايات في المغرب - صفحة 2 - مكتبة الفقراء', $second['title']);
        $this->assertSame(route('by-category', $novels) . '?page=2', $second['canonical']);

        $english = $this->category(9, 'English Books');
        $french  = $this->category(79, 'French');
        $this->assertSame('Romance: English Books in Morocco - Page 3 - مكتبة الفقراء',
            $this->meta->forCategory($this->category(376, 'Romance', $english), 95, null, 3)['title']);
        $this->assertSame('Roman : livres en français au Maroc - Page 2 - مكتبة الفقراء',
            $this->meta->forCategory($this->category(386, 'roman', $french), 33, null, 2)['title']);
    }

    public function test_page_number_survives_a_long_name_and_an_admin_title(): void
    {
        $long  = $this->category(11, 'كتب ' . str_repeat('تاريخ وحضارة ', 5));
        $title = $this->meta->forCategory($long, 40, null, 12)['title'];
        $this->assertLessThanOrEqual(70, mb_strlen($title));
        $this->assertStringEndsWith(' - صفحة 12', $title);

        $c = $this->category(10, 'روايات');
        $c->meta_title = 'عنوان من الإدارة';
        $this->assertSame('عنوان من الإدارة - صفحة 2', $this->meta->forCategory($c, 449, null, 2)['title']);
    }

    public function test_author_and_publisher_descriptions(): void
    {
        $author = new Author(['name' => 'أدهم شرقاوي ']);
        $author->slug = 'a';
        $seo = $this->meta->forAuthor($author, 22, $this->books('أ', 'ب', 'ج'));
        $this->assertSame('كتب أدهم شرقاوي - مكتبة الفقراء', $seo['title']);
        $this->assertSame('كتب أدهم شرقاوي في مكتبة الفقراء: 22 كتابًا بأسعار مناسبة مع التوصيل داخل المغرب، منها «أ» و«ب» و«ج».', $seo['description']);

        // A biography does not replace the store line; an admin description does.
        $author->biography = 'نبذة حقيقية عن الكاتب.';
        $this->assertSame('كتب أدهم شرقاوي في مكتبة الفقراء: 22 كتابًا بأسعار مناسبة مع التوصيل داخل المغرب، منها «أ».', $this->meta->forAuthor($author, 22, $this->books('أ'))['description']);
        $author->meta_description = 'وصف من الإدارة.';
        $this->assertSame('وصف من الإدارة.', $this->meta->forAuthor($author, 22, $this->books('أ'))['description']);

        $publisher = new PublishingHouse(['name' => 'دار التنوير']);
        $publisher->slug = 'p';
        $seo = $this->meta->forPublisher($publisher, 27, $this->books('أ', 'ب', 'ج', 'د'));
        $this->assertSame('إصدارات دار التنوير - مكتبة الفقراء', $seo['title']);
        $this->assertSame('إصدارات دار التنوير في مكتبة الفقراء: 27 كتابًا بأسعار مناسبة مع التوصيل داخل المغرب، منها «أ» و«ب» و«ج».', $seo['description']);
    }

    public function test_edition_label(): void
    {
        $book = new Book(['title' => '1984', 'language' => 'english']);
        $book->setRelation('publishingHouse', new PublishingHouse(['name' => 'Penguin']));

        $this->assertNull($this->meta->editionLabel($book, collect()));
        $this->assertSame('بالإنجليزية', $this->meta->editionLabel($book, collect(['arabic'])));
        // Another copy in the same language: the publisher tells them apart.
        $this->assertSame('Penguin', $this->meta->editionLabel($book, collect(['english'])));
    }

    public function test_accessories_are_counted_as_products(): void
    {
        $items = collect(['مصباح قراءة', 'فواصل كتب'])->map(fn ($t) => new Book(['title' => $t, 'type' => 'accessory']));
        $seo   = $this->meta->forCategory($this->category(80, 'Accessories'), 8, $items);

        $this->assertSame('Accessories في مكتبة الفقراء: 8 منتجات بأسعار مناسبة مع التوصيل داخل المغرب، منها «مصباح قراءة» و«فواصل كتب».', $seo['description']);
    }

    public function test_series_name_is_not_doubled(): void
    {
        $series = new \App\Models\Series(['name' => 'سلسلة أرض زيكولا', 'slug' => 's']);
        $this->assertSame('سلسلة أرض زيكولا - مكتبة الفقراء', $this->meta->forSeries($series)['title']);

        $series = new \App\Models\Series(['name' => 'هاري بوتر', 'slug' => 's2']);
        $this->assertSame('سلسلة هاري بوتر - مكتبة الفقراء', $this->meta->forSeries($series)['title']);
    }

    public function test_book_description_loses_markdown(): void
    {
        // A title no live book has, so the edition lookup finds nothing.
        $book = new Book([
            'title'       => 'zz-meta-test-' . uniqid(),
            'description' => "# Caught Up – Rewritten Description\n\n**Kai**\n\n---\n\nAs a Chicago pitcher, I do everything alone.",
        ]);
        $book->slug = 'zz';

        $this->assertSame('Kai As a Chicago pitcher, I do everything alone.', $this->meta->forBook($book)['description']);
    }

    public function test_titles_are_cut_at_a_word(): void
    {
        $author = new Author(['name' => str_repeat('اسم ', 20)]);
        $author->slug = 'b';
        $title = $this->meta->forAuthor($author)['title'];

        $this->assertLessThanOrEqual(70, mb_strlen($title));
        $this->assertStringEndsWith('اسم', $title);
    }
}
