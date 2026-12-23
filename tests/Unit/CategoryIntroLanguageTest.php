<?php

namespace Tests\Unit;

use App\Models\Category;
use Tests\TestCase;

/**
 * Category::languageTree() and introLanguage(), on unsaved models: parents
 * are set as relations, no database rows are read or written.
 */
class CategoryIntroLanguageTest extends TestCase
{
    private int $nextId = 1;

    private function category(string $name, ?Category $parent = null, ?string $intro = null): Category
    {
        $c = new Category(['name' => $name, 'parent_id' => $parent?->id, 'editorial_content' => $intro]);
        $c->id = $this->nextId++;
        $c->setRelation('parent', $parent);

        return $c;
    }

    public function test_the_tree_comes_from_the_root_name(): void
    {
        $english = $this->category('English Books');
        $french  = $this->category(" French\u{200F} ");

        $this->assertSame('english', $english->languageTree());
        $this->assertSame('english', $this->category('Romance', $english)->languageTree());
        $this->assertSame('french', $this->category('Thriller', $this->category('roman', $french))->languageTree());
        $this->assertNull($this->category('روايات')->languageTree());
        $this->assertNull($this->category('رومانسي', $this->category('روايات'))->languageTree());
    }

    public function test_the_intro_language_needs_the_tree_and_a_text_without_arabic_letters(): void
    {
        $english = $this->category('English Books');
        $french  = $this->category('French');

        $this->assertSame('en', $this->category('Romance', $english, 'Love stories in English.')->introLanguage());
        $this->assertSame('fr', $this->category('roman', $french, 'Des romans en français.')->introLanguage());
        $this->assertSame('fr', $french->setAttribute('editorial_content', 'Des livres en français.')->introLanguage());

        // Arabic text in the English tree, and Latin text in an Arabic category, stay the page's Arabic.
        $this->assertNull($this->category('Romance', $english, "Love stories.\n\nروايات حب.")->introLanguage());
        $this->assertNull($this->category('روايات', null, 'Novels.')->introLanguage());
    }
}
