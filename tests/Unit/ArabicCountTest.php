<?php

namespace Tests\Unit;

use App\Support\ArabicCount;
use PHPUnit\Framework\TestCase;

class ArabicCountTest extends TestCase
{
    /** @dataProvider bookCounts */
    public function test_books_agree_with_the_number(int $n, string $expected): void
    {
        $this->assertSame($expected, ArabicCount::books($n));
    }

    public function bookCounts(): array
    {
        return [
            [0, '0 كتاب'],
            [1, 'كتاب واحد'],
            [2, 'كتابان'],
            [3, '3 كتب'],
            [6, '6 كتب'],
            [10, '10 كتب'],
            [11, '11 كتابًا'],
            [22, '22 كتابًا'],
            [99, '99 كتابًا'],
            [100, '100 كتاب'],
            [101, '101 كتاب'],
            [102, '102 كتاب'],
            [105, '105 كتب'],
            [426, '426 كتابًا'],
            [1000, '1000 كتاب'],
        ];
    }

    public function test_volumes(): void
    {
        $this->assertSame('جزء واحد', ArabicCount::volumes(1));
        $this->assertSame('جزءان', ArabicCount::volumes(2));
        $this->assertSame('5 أجزاء', ArabicCount::volumes(5));
        $this->assertSame('12 جزءًا', ArabicCount::volumes(12));
    }
}
