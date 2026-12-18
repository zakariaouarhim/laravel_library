<?php

namespace App\Support;

/**
 * Arabic number agreement for a counted noun written with digits:
 * 1 كتاب واحد, 2 كتابان, 3–10 كتب, 11–99 كتابًا, 100 كتاب. From 100 on, the
 * last two digits decide (105 كتب, 126 كتابًا, 101 كتاب), as in CLDR's
 * Arabic plural rules.
 */
class ArabicCount
{
    public static function books(int $n): string
    {
        return self::format($n, [
            'one'   => 'كتاب واحد',
            'two'   => 'كتابان',
            'few'   => 'كتب',
            'many'  => 'كتابًا',
            'other' => 'كتاب',
        ]);
    }

    /** Non-book products (accessories): منتج واحد, منتجان, 8 منتجات, 12 منتجًا. */
    public static function products(int $n): string
    {
        return self::format($n, [
            'one'   => 'منتج واحد',
            'two'   => 'منتجان',
            'few'   => 'منتجات',
            'many'  => 'منتجًا',
            'other' => 'منتج',
        ]);
    }

    /** Store sections (categories): قسم واحد, قسمان, 5 أقسام, 169 قسمًا. */
    public static function sections(int $n): string
    {
        return self::format($n, [
            'one'   => 'قسم واحد',
            'two'   => 'قسمان',
            'few'   => 'أقسام',
            'many'  => 'قسمًا',
            'other' => 'قسم',
        ]);
    }

    /** Volumes of a series: جزء واحد, جزءان, 5 أجزاء, 12 جزءًا. */
    public static function volumes(int $n): string
    {
        return self::format($n, [
            'one'   => 'جزء واحد',
            'two'   => 'جزءان',
            'few'   => 'أجزاء',
            'many'  => 'جزءًا',
            'other' => 'جزء',
        ]);
    }

    /**
     * @param array{one: string, two: string, few: string, many: string, other: string} $forms
     *        one and two are the whole phrase; few, many and other follow the number.
     */
    public static function format(int $n, array $forms): string
    {
        if ($n === 1) {
            return $forms['one'];
        }
        if ($n === 2) {
            return $forms['two'];
        }

        $lastTwo = $n % 100;
        if ($lastTwo >= 3 && $lastTwo <= 10) {
            return "{$n} {$forms['few']}";
        }
        if ($lastTwo >= 11) {
            return "{$n} {$forms['many']}";
        }

        return "{$n} {$forms['other']}";
    }
}
