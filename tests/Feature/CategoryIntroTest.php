<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The category intro text (editorial_content) on the category page: its first
 * paragraph above the books, the rest below them, on page 1 only, and the
 * meta description stays the generated one. Runs against the dev database
 * inside a transaction rolled back after each test (DatabaseTransactions,
 * never RefreshDatabase).
 */
class CategoryIntroTest extends TestCase
{
    use DatabaseTransactions;

    /** A new category holding 14 live books: two pages of 12. */
    private function categoryWithBooks(array $attributes): Category
    {
        $category = Category::create($attributes + ['name' => 'zz intro test']);
        $ids = Book::active()->standardOnly()->orderBy('id')->limit(14)->pluck('id');
        $this->assertCount(14, $ids);

        DB::table('book_category')->insert($ids->map(fn ($id) => [
            'book_id' => $id, 'category_id' => $category->id, 'is_primary' => false,
            'created_at' => now(), 'updated_at' => now(),
        ])->all());

        return $category;
    }

    private function page(Category $category, int $page = 1): string
    {
        $params = $page > 1 ? [$category, 'page' => $page] : [$category];

        return $this->get(route('by-category', $params))->assertOk()->getContent();
    }

    private function collectionPage(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $blocks);
        foreach ($blocks[1] as $json) {
            $data = json_decode($json, true);
            if (($data['@type'] ?? null) === 'CollectionPage') {
                return $data;
            }
        }
        $this->fail('The page has no CollectionPage.');
    }

    private function metaDescription(string $html): string
    {
        preg_match('#<meta name="description" content="([^"]*)"#', $html, $match);

        return html_entity_decode($match[1] ?? '', ENT_QUOTES);
    }

    public function test_page_one_shows_the_first_paragraph_above_the_books_and_the_rest_below(): void
    {
        $category = $this->categoryWithBooks([
            'editorial_content' => "Lead <b>one</b>.\r\n\r\nSecond para.\n \nThird para.  \n\n\n",
        ]);
        $html = $this->page($category);

        $positions = [
            'lead'   => strpos($html, '<p>Lead &lt;b&gt;one&lt;/b&gt;.</p>'),
            'books'  => strpos($html, 'books-container'),
            'title'  => strpos($html, 'عن قسم zz intro test'),
            'second' => strpos($html, '<p>Second para.</p>'),
            'third'  => strpos($html, '<p>Third para.</p>'),
        ];
        foreach ($positions as $name => $position) {
            $this->assertNotFalse($position, "{$name} is missing");
        }
        $this->assertSame(array_keys($positions), array_keys(collect($positions)->sort()->all()), 'out of order');
        $this->assertStringNotContainsString('<b>one</b>', $html);
        // Not in the English or French tree: the page's Arabic, right to left.
        $this->assertSame(2, substr_count($html, '<div class="category-editorial-body">'));

        // Google's copy of the collection is the visible first paragraph.
        $this->assertSame('Lead <b>one</b>.', $this->collectionPage($html)['description']);
        $this->assertSame('كتب zz intro test', $this->collectionPage($html)['name']);

        // The meta description stays the generated line.
        $meta = $this->metaDescription($html);
        $this->assertStringContainsString('مكتبة الفقراء', $meta);
        $this->assertStringNotContainsString('Lead', $meta);
    }

    public function test_page_two_shows_no_intro(): void
    {
        $category = $this->categoryWithBooks(['editorial_content' => "Lead one.\n\nSecond para."]);
        $html = $this->page($category, 2);

        $this->assertStringNotContainsString('Lead one.', $html);
        $this->assertStringNotContainsString('Second para.', $html);
        $this->assertStringNotContainsString('category-editorial', $html);
        $this->assertArrayNotHasKey('description', $this->collectionPage($html));
    }

    public function test_one_paragraph_has_no_lower_panel_and_a_blank_intro_shows_nothing(): void
    {
        $html = $this->page($this->categoryWithBooks(['editorial_content' => 'Only one paragraph.']));
        $this->assertStringContainsString('<p>Only one paragraph.</p>', $html);
        $this->assertStringNotContainsString('category-editorial-more', $html);

        $html = $this->page($this->categoryWithBooks(['editorial_content' => "  \n\n  "]));
        $this->assertStringNotContainsString('category-editorial', $html);
        $this->assertArrayNotHasKey('description', $this->collectionPage($html));
    }

    /** The English Books or French root of the dev database (ids differ between environments). */
    private function root(string $name): Category
    {
        $root = Category::whereNull('parent_id')->where('name', $name)->first();
        $this->assertNotNull($root, "no {$name} root category");

        return $root;
    }

    public function test_an_english_intro_reads_left_to_right_under_an_english_heading(): void
    {
        $html = $this->page($this->categoryWithBooks([
            'parent_id'         => $this->root('English Books')->id,
            'editorial_content' => "Lead one.\n\nSecond para.",
        ]));

        $this->assertSame(2, substr_count($html, '<div class="category-editorial-body" lang="en" dir="ltr">'));
        $this->assertStringContainsString('<h2 class="category-editorial-title">About zz intro test</h2>', $html);
        $this->assertStringNotContainsString('عن قسم zz intro test', $html);
        $this->assertSame('zz intro test', $this->collectionPage($html)['name']);
        $this->assertSame('Lead one.', $this->collectionPage($html)['description']);
    }

    public function test_a_french_intro_is_marked_french_and_the_french_root_has_its_own_heading(): void
    {
        $french = $this->root('French');
        $intro  = "Premier paragraphe.\n\nDeuxième paragraphe.";

        $html = $this->page($this->categoryWithBooks(['parent_id' => $french->id, 'editorial_content' => $intro]));
        $this->assertSame(2, substr_count($html, '<div class="category-editorial-body" lang="fr" dir="ltr">'));
        $this->assertStringContainsString('<h2 class="category-editorial-title">À propos du rayon zz intro test</h2>', $html);

        $french->update(['editorial_content' => $intro]);
        $html = $this->page($french);
        $this->assertSame(2, substr_count($html, '<div class="category-editorial-body" lang="fr" dir="ltr">'));
        $this->assertStringContainsString('<h2 class="category-editorial-title">À propos de nos livres en français</h2>', $html);
        $this->assertSame($french->name, $this->collectionPage($html)['name']);
    }

    public function test_an_arabic_intro_in_the_english_tree_stays_right_to_left(): void
    {
        $html = $this->page($this->categoryWithBooks([
            'parent_id'         => $this->root('English Books')->id,
            'editorial_content' => "مقدمة قصيرة.\n\nفقرة ثانية.",
        ]));

        $this->assertSame(2, substr_count($html, '<div class="category-editorial-body">'));
        $this->assertStringNotContainsString('category-editorial-body" lang=', $html);
        $this->assertStringContainsString('<h2 class="category-editorial-title">عن قسم zz intro test</h2>', $html);
    }

    public function test_the_admin_meta_description_still_wins(): void
    {
        $html = $this->page($this->categoryWithBooks([
            'editorial_content' => "Lead one.\n\nSecond para.",
            'meta_description'  => 'Admin description.',
        ]));

        $this->assertSame('Admin description.', $this->metaDescription($html));
        $this->assertSame('Admin description.', $this->collectionPage($html)['description']);
    }
}
