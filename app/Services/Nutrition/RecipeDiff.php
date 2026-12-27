<?php

namespace App\Services\Nutrition;

use App\Enums\ServingUnit;

/**
 * What changed between two readings of a recipe (RecipeSnapshots), as people say it: «زيت الزيتون
 * من 30 غ لـ 60 غ». Pure. Used where the approver sees why a meal waits again, and in the notice a
 * restaurant gets when its nutritionist edits a recipe.
 *
 * @phpstan-import-type Line from RecipeSnapshots
 * @phpstan-import-type Prep from RecipeSnapshots
 * @phpstan-import-type Snapshot from RecipeSnapshots
 */
final class RecipeDiff
{
    /**
     * @param  Snapshot|null  $was  null when it was never kept: nothing can be told
     * @param  Snapshot|null  $now
     * @return list<string>
     */
    public static function between(?array $was, ?array $now): array
    {
        if ($was === null || $now === null) {
            return [];
        }

        $changes = self::lines($was['lines'], $now['lines']);
        // What the restaurant made that is in it before and after, itself changed: named by the food
        // inside it.
        $made = fn (array $recipe): array => $recipe['preparations'] + ($recipe['inside'] ?? []);
        foreach (array_intersect_key($made($now), $before = $made($was)) as $id => $one) {
            array_push($changes, ...self::lines($before[$id]['lines'], $one['lines'], " بـ«{$one['name']}»"));
            array_push($changes, ...self::weight("وزن «{$one['name']}»", $before[$id]['weight'], $one['weight']));
        }
        // Compared as written: the kept one comes back from JSON, where 500.0 is 500.
        if (self::number($was['servings']) !== self::number($now['servings'])) {
            $changes[] = 'العدد من '.self::number($was['servings']).' لـ '.self::number($now['servings']);
        }
        array_push($changes, ...self::weight(RecipeAnalysisService::FINAL_WEIGHT, $was['weight'], $now['weight']));
        if ($was['sold'] !== $now['sold']) {
            $changes[] = 'بينباع: '.self::sold($now['sold']).' بدل '.self::sold($was['sold']);
        }

        return $changes;
    }

    /**
     * The same for a preparation read on its own: «تمر من 400 غ لـ 500 غ». Its name is not part of
     * what it is made of.
     *
     * @param  Prep|null  $was
     * @param  Prep|null  $now
     * @return list<string>
     */
    public static function preparation(?array $was, ?array $now): array
    {
        return $was === null || $now === null ? []
            : [...self::lines($was['lines'], $now['lines']), ...self::weight('الوزن بعد التحضير', $was['weight'], $now['weight'])];
    }

    /**
     * What a preparation, or a product, is made of, as written: «تمر 400 غ، حليب 200 غ. بعد التحضير 500 غ».
     *
     * @param  Prep  $made
     */
    public static function contents(array $made, bool $product = false): string
    {
        $foods = array_map(fn (array $line) => $line['food'].($line['form'] ? " ({$line['form']})" : '').' '.self::amount($line), $made['lines']);

        return ($foods === [] ? 'بلا مكوّنات بعد' : implode('، ', $foods))
            .($made['weight'] !== null ? '. بعد '.($product ? 'الطبخ ' : 'التحضير ').self::number($made['weight']).' غ' : '');
    }

    /**
     * One sentence of them, cut short for a table row or a notice.
     *
     * @param  list<string>  $changes
     */
    public static function text(array $changes, int $max = 4): string
    {
        $more = count($changes) - $max;

        return implode('، ', array_slice($changes, 0, $max)).($more > 0 ? '، وغيرها' : '');
    }

    /** "1,250" · "0.5" */
    public static function number(float $value): string
    {
        $text = number_format($value, 2);

        return rtrim(rtrim($text, '0'), '.');
    }

    /**
     * The same food in the same form is the same row, wherever it moved in the list.
     *
     * @param  list<Line>  $was
     * @param  list<Line>  $now
     * @return list<string>
     */
    private static function lines(array $was, array $now, string $in = ''): array
    {
        [$was, $now] = [self::keyed($was), self::keyed($now)];
        $gone = array_diff_key($was, $now);
        $new = array_diff_key($now, $was);

        $changes = [];
        foreach (array_intersect_key($now, $was) as $key => $line) {
            $before = $was[$key];
            if (self::amount($before) !== self::amount($line)) {
                $changes[] = $line['food'].$in.' من '.self::amount($before).' لـ '.self::amount($line);
            }
            if ($before['after'] !== $line['after']) {
                $changes[] = $line['food'].$in.($line['after'] ? ' صار على الوجه' : ' صار جوّا الطبخة');
            }
            if ($before['ref'] !== $line['ref']) {
                $changes[] = $line['food'].$in.' تغيّر مصدر أرقامه';
            }
        }
        // Raw lentils out and boiled ones in share a name: the form tells them apart.
        $shared = array_intersect(array_column($gone, 'food'), array_column($new, 'food'));
        $name = fn (array $line) => $line['food'].(in_array($line['food'], $shared, true) && $line['form'] ? " ({$line['form']})" : '');
        foreach ($new as $line) {
            $changes[] = 'انضاف '.$name($line).$in.' '.self::amount($line);
        }
        foreach ($gone as $line) {
            $changes[] = 'انشال '.$name($line).$in;
        }

        return $changes;
    }

    /**
     * @param  list<Line>  $lines
     * @return array<string, Line>
     */
    private static function keyed(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $n = 1;
            while (isset($out["{$line['key']}|{$n}"])) {
                $n++;
            }
            $out["{$line['key']}|{$n}"] = $line;
        }

        return $out;
    }

    /**
     * "400 غ", "2 حبة (وسط)": as it was written.
     *
     * @param  Line  $line
     */
    public static function amount(array $line): string
    {
        return trim(self::number($line['amount'])." {$line['unit']}").($line['size'] ? " ({$line['size']})" : '');
    }

    /** @return list<string> */
    private static function weight(string $what, ?float $was, ?float $now): array
    {
        return match (true) {
            $was === null && $now === null => [],
            $was === null => ["انكتب {$what}: ".self::number((float) $now).' غ'],
            $now === null => ["انشال {$what}"],
            self::number($was) === self::number($now) => [],
            default => ["{$what} من ".self::number($was).' غ لـ '.self::number($now).' غ'],
        };
    }

    private static function sold(string $unit): string
    {
        return (ServingUnit::tryFrom($unit) ?? ServingUnit::Plate)->getLabel();
    }
}
