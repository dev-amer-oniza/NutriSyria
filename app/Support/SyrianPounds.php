<?php

namespace App\Support;

use App\Services\Import\ArabicNormalizer;

/**
 * Prices in new Syrian pounds, whole numbers (the owner's decision 1a). One new pound is 100 old
 * ones: the panel writes the old amount next to a typed price, so an old price typed by habit
 * is seen at once.
 */
final class SyrianPounds
{
    public const UNIT = 'ل.س';

    public const OLD_PER_NEW = 100;

    /** The highest price accepted, far above any one dish, box or tray: a slip, not a price. */
    public const MAX = 100000;

    /** "1,250" */
    public static function number(int $price): string
    {
        return number_format($price);
    }

    /** "1,250 ل.س", for the panel; the site sets the number in its own type (components/price). */
    public static function text(int $price): string
    {
        return self::number($price).' '.self::UNIT;
    }

    /** "350 جديدة = 35,000 قديمة" */
    public static function inOld(int $price): string
    {
        return self::number($price).' جديدة = '.self::number($price * self::OLD_PER_NEW).' قديمة';
    }

    /**
     * What was typed as a price: Arabic digits and thousands separators are fine ("١٬٢٥٠").
     *
     * @return int|false|null null = left empty, false = not a whole number
     */
    public static function read(mixed $typed): int|false|null
    {
        $text = trim((string) (is_scalar($typed) ? $typed : ''));
        if ($text === '') {
            return null;
        }
        $digits = str_replace([',', '٬', '،', ' '], '', strtr($text, ArabicNormalizer::DIGITS));

        return preg_match('/^\d{1,9}$/', $digits) ? (int) $digits : false;
    }
}
