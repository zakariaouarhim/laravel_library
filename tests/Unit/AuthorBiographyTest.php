<?php

namespace Tests\Unit;

use App\Models\Author;
use Tests\TestCase;

/**
 * Which biography a book shows when its author is one spelling of a merged
 * author, on unsaved models: no database rows are read or written (the root
 * is set as the canonical relation).
 */
class AuthorBiographyTest extends TestCase
{
    private function author(int $id, ?string $bio, ?Author $root = null): Author
    {
        $a = new Author(['name' => "a{$id}"]);
        $a->id        = $id;
        $a->biography = $bio;
        $a->canonical_author_id = $root?->id;
        $a->setRelation('canonical', $root);

        return $a;
    }

    public function test_a_merged_spelling_shows_the_root_biography(): void
    {
        $root  = $this->author(22, 'نبذة السجل الرئيسي');
        $alias = $this->author(14, 'نبذة قديمة على التهجئة', $root);

        $this->assertSame('نبذة السجل الرئيسي', $alias->groupBiography());
        $this->assertSame('نبذة السجل الرئيسي', $root->groupBiography());
    }

    public function test_the_spelling_keeps_its_own_biography_when_the_root_has_none(): void
    {
        $root  = $this->author(511, null);
        $alias = $this->author(26, 'نبذة على التهجئة', $root);

        $this->assertSame('نبذة على التهجئة', $alias->groupBiography());
        $this->assertNull($root->groupBiography());
    }

    public function test_an_alias_whose_root_is_gone_shows_its_own(): void
    {
        $alias = $this->author(626, 'نبذة', null);
        $alias->canonical_author_id = 23;

        $this->assertSame('نبذة', $alias->groupBiography());
    }

    public function test_no_biography_anywhere_gives_null(): void
    {
        $root  = $this->author(674, '');
        $alias = $this->author(673, null, $root);

        $this->assertNull($alias->groupBiography());
    }
}
