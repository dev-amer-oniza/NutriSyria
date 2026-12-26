<?php

namespace App\Support;

/** A number written short for people: 8.5, not 8.50; 8, not 8.0. */
final class Amount
{
    public static function short(float|int|string|null $value, int $decimals = 2): string
    {
        $text = number_format((float) $value, $decimals, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /**
     * A nutrition value in the panel: always two decimals (the owner's decision 5a), and rounded
     * here alone. "+" when a food's part of it is not known, so it is at least this much.
     */
    public static function value(?float $value, bool $atLeast = false): string
    {
        return $value === null ? '—' : number_format($value, 2).($atLeast ? '+' : '');
    }
}
