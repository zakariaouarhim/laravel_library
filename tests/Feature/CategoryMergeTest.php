<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\CategoryRedirect;
use App\Models\UserModel;
use App\Services\CategoryMergeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Merging a category into another (CategoryMergeService) and the 301 from its
 * old address. Runs against the dev database inside a transaction that is
 * rolled back after each test (DatabaseTransactions, never RefreshDatabase):
 * every table involved is InnoDB, so nothing it creates is kept.
 */
class CategoryMergeTest extends TestCase
{
    use DatabaseTransactions;

    private Category $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = Category::create(['name' => 'zz merge test root']);
    }

    private function child(string $name): Category
    {
        return Category::create(['name' => "zz merge test {$name}", 'parent_id' => $this->root->id]);
    }

    private function link(int $bookId, Category $category, bool $primary): void
    {
        DB::table('book_category')->insert([
            'book_id' => $bookId, 'category_id' => $category->id, 'is_primary' => $primary,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function links(Category $category): array
    {
        return DB::table('book_category')->where('category_id', $category->id)
            ->orderBy('book_id')->pluck('is_primary', 'book_id')->map(fn ($p) => (bool) $p)->all();
    }

    public function test_books_move_and_a_book_in_both_keeps_one_link(): void
    {
        $books = Book::orderBy('id')->limit(4)->pluck('id')->all();
        $users = UserModel::orderBy('id')->limit(2)->pluck('id')->all();
        if (count($books) < 4 || count($users) < 2) {
            $this->markTestSkipped('The dev database needs 4 books and 2 users.');
        }
        [$onlyA, $bothPrimaryA, $onlyB, $bothPrimaryB] = $books;
        $a = $this->child('a');
        $b = $this->child('b');

        $this->link($onlyA, $a, true);
        $this->link($bothPrimaryA, $a, true);
        $this->link($bothPrimaryA, $b, false);
        $this->link($onlyB, $b, true);
        $this->link($bothPrimaryB, $a, false);
        $this->link($bothPrimaryB, $b, true);
        DB::table('books')->where('id', $onlyA)->update(['category_id' => $a->id]);
        DB::table('user_category_interests')->insert([
            ['user_id' => $users[0], 'category_id' => $a->id, 'score' => 5],
            ['user_id' => $users[0], 'category_id' => $b->id, 'score' => 3],
            ['user_id' => $users[1], 'category_id' => $a->id, 'score' => 2],
        ]);
        $slug = $a->slug;

        $result = app(CategoryMergeService::class)->merge($a, $b);

        $this->assertSame(['moved' => 1, 'already' => 2], $result);
        $this->assertNull(Category::find($a->id));
        $this->assertSame(
            [$onlyA => true, $bothPrimaryA => true, $onlyB => true, $bothPrimaryB => true],
            $this->links($b)
        );
        $this->assertSame($b->id, (int) DB::table('books')->where('id', $onlyA)->value('category_id'));
        $this->assertSame(
            [$users[0] => '3.00', $users[1] => '2.00'],
            DB::table('user_category_interests')->where('category_id', $b->id)->orderBy('user_id')->pluck('score', 'user_id')->all()
        );

        $redirect = CategoryRedirect::where('old_slug', $slug)->firstOrFail();
        $this->assertSame([$a->id, $b->id], [(int) $redirect->old_category_id, (int) $redirect->category_id]);
        $this->assertSame('zz merge test a', $redirect->snapshot['category']['name']);
        $this->assertCount(3, $redirect->snapshot['book_category']);
    }

    public function test_the_old_address_301s_on_the_store_only(): void
    {
        $a = $this->child('a');
        $b = $this->child('b');
        [$slug, $id] = [$a->slug, $a->id];
        app(CategoryMergeService::class)->merge($a, $b);

        $this->get(route('by-category', $slug))->assertStatus(301)->assertRedirect(route('by-category', $b));
        $this->get(route('by-category', $slug) . '?sort=newest&page=2')
            ->assertStatus(301)->assertRedirect(route('by-category', [$b, 'sort' => 'newest', 'page' => 2]));
        $this->get(route('by-category', $id))->assertStatus(301)->assertRedirect(route('by-category', $b));
        $this->get("/categories/{$id}")->assertStatus(301)->assertRedirect(route('by-category', $b));
        $this->get(route('by-category', 'zz-merge-test-no-such-category'))->assertNotFound();

        // A stale admin tab must not reach the category that took the books.
        $admin = UserModel::whereIn('role', ['admin', 'super_admin'])->first();
        if ($admin) {
            $this->actingAs($admin)->putJson("/admin/categories/{$id}", ['name' => 'renamed'])->assertNotFound();
            $this->assertSame('zz merge test b', $b->fresh()->name);
        }
    }

    public function test_a_second_merge_keeps_the_old_address_one_hop(): void
    {
        $a = $this->child('a');
        $b = $this->child('b');
        $c = $this->child('c');
        $slug = $a->slug;
        $merger = app(CategoryMergeService::class);

        $merger->merge($a, $b);
        $merger->merge($b, $c);

        $this->get(route('by-category', $slug))->assertStatus(301)->assertRedirect(route('by-category', $c));
    }

    public function test_it_refuses_itself_and_a_category_with_subcategories(): void
    {
        $a = $this->child('a');
        $merger = app(CategoryMergeService::class);

        foreach ([[$a, $a], [$this->root, $a]] as [$from, $into]) {
            try {
                $merger->merge($from, $into);
                $this->fail('merge should have been refused');
            } catch (\DomainException $e) {
                $this->assertNotNull(Category::find($from->id));
            }
        }
    }

    public function test_the_admin_endpoint(): void
    {
        $admin = UserModel::whereIn('role', ['admin', 'super_admin'])->first();
        if (!$admin) {
            $this->markTestSkipped('No admin user in the dev database.');
        }
        $a = $this->child('a');
        $b = $this->child('b');

        $this->actingAs($admin)->postJson("/admin/categories/{$a->id}/merge", ['into' => $a->id])
            ->assertStatus(422)->assertJson(['success' => false]);
        $this->actingAs($admin)->postJson("/admin/categories/{$a->id}/merge", ['into' => $b->id])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertNull(Category::find($a->id));
    }
}
