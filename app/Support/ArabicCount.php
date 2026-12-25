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

    public static function recipes(int $n): string
    {
        return match (true) {
            $n === 1 => 'وصفة وحدة',
            $n === 2 => 'وصفتين',
            $n % 100 >= 3 && $n % 100 <= 10 => "{$n} وصفات",
            default => "{$n} وصفة",
        };
    }

    public static function days(int $n): string
    {
        return match (true) {
            $n === 1 => 'يوم واحد',
            $n === 2 => 'يومين',
            $n % 100 >= 3 && $n % 100 <= 10 => "{$n} أيام",
            default => "{$n} يوم",
        };
    }

    /**
     * Their names, the first few: «بارفيه، كيك، و3 غيرها».
     *
     * @param  iterable<string>  $names
     */
    public static function names(iterable $names, int $max = 5): string
    {
        $all = [...$names];
        $more = count($all) - $max;

        return implode('، ', array_slice($all, 0, $max)).($more > 0 ? "، و{$more} غيرها" : '');
    }
}
