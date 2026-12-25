<?php

namespace App\Support;

/** How many meals, as people say it: وجبة وحدة، وجبتين، 3 وجبات، 11 وجبة. */
final class ArabicCount
{
    public static function meals(int $n): string
    {
        return match (true) {
            $n === 1 => 'وجبة وحدة',
            $n === 2 => 'وجبتين',
            $n % 100 >= 3 && $n % 100 <= 10 => "{$n} وجبات",
            default => "{$n} وجبة",
        };
    }
}
