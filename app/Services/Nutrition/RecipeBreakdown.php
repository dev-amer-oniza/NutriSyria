<?php

namespace App\Services\Nutrition;

use App\Data\Nutrition\IngredientShare;

/**
 * «كل مكوّن شو فيه؟»: what each row of a recipe gives to one unit sold. Pure, and worked out from
 * the very lines the totals were added up from (RecipeAnalysisResult::$ingredients), so the rows
 * always add up to the total beside them.
 */
final readonly class RecipeBreakdown
{
    /**
     * @param  list<IngredientShare>  $rows  in the recipe's order
     * @param  array<string, int>  $top  nutrient code => the row that gives most of it
     */
    private function __construct(public array $rows, public array $top) {}

    public static function of(RecipeAnalysisResult $result): self
    {
        $codes = array_map(fn (array $total) => $total['nutrient']['code'], $result->totals);

        $grouped = [];
        foreach ($result->ingredients as $i => $line) {
            $grouped[$line['row'] ?? $i][] = $line;
        }
        $rows = array_map(fn (array $lines) => ($lines[0]['preparation'] ?? false)
            ? self::preparation($lines, $codes, $result->servings)
            : self::food($lines[0], $codes, $result->servings), array_values($grouped));

        return new self($rows, self::top($rows, $codes));
    }

    /**
     * The foods whose amount of any of these nutrients no source gives: their total is "at least".
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function unknown(array $codes): array
    {
        $names = [];
        foreach ($this->foods() as $food) {
            if ($food->problem === null && array_filter($codes, fn (string $code) => ($food->amounts[$code] ?? null) === null)) {
                $names[] = $food->name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The values among these taken from another source of the same food, as the notes under the
     * table say it.
     *
     * @param  list<string>  $codes
     * @return array<string, array<string, list<string>>> food => source => nutrient codes
     */
    public function borrowed(array $codes): array
    {
        $out = [];
        foreach ($this->foods() as $food) {
            foreach (array_intersect_key($food->filled, array_flip($codes)) as $code => $source) {
                if ($source !== '' && ! in_array($code, $out[$food->name][$source] ?? [], true)) {
                    $out[$food->name][$source][] = $code;
                }
            }
        }

        return $out;
    }

    /** @return list<string> the foods whose calories were worked out from their macros */
    public function computed(): array
    {
        return array_values(array_unique(array_map(
            fn (IngredientShare $food) => $food->name,
            array_filter($this->foods(), fn (IngredientShare $food) => in_array('', $food->filled, true)),
        )));
    }

    /** @return list<IngredientShare> every food, those inside a preparation in its place */
    private function foods(): array
    {
        return array_merge(...array_map(fn (IngredientShare $row) => $row->foods !== [] ? $row->foods : [$row], $this->rows));
    }

    /**
     * @param  array<string, mixed>  $line  one of the calculator's lines
     * @param  array<int, string>  $codes  by nutrient id
     */
    private static function food(array $line, array $codes, float $servings): IngredientShare
    {
        $amounts = $filled = [];
        foreach ($codes as $id => $code) {
            $value = $line['nutrients'][$id] ?? null;
            $amounts[$code] = $value !== null && $line['grams'] !== null ? $line['grams'] / 100 * $value['amount'] / $servings : null;
            if (isset($value['origin'])) {
                $filled[$code] = $value['origin']['type'] === 'borrowed' ? (string) ($value['origin']['source'] ?? '') : '';
            }
        }

        return new IngredientShare(
            name: $line['food'] ?? $line['label'],
            form: $line['form'] ?? null,
            source: $line['source'] ?? null,
            grams: $line['grams'] !== null ? $line['grams'] / $servings : null,
            rawGrams: null,
            problem: $line['grams'] === null ? ($line['problem'] ?? '') : null,
            after: (bool) $line['is_added_after_cooking'],
            preparation: false,
            amounts: $amounts,
            partial: [],
            filled: $filled,
        );
    }

    /**
     * @param  non-empty-list<array<string, mixed>>  $lines  its foods, or the one line that says why it cannot be weighed
     * @param  array<int, string>  $codes
     */
    private static function preparation(array $lines, array $codes, float $servings): IngredientShare
    {
        $blocked = $lines[0]['grams'] === null;
        // Put on top together: its own row says so, once.
        $foods = $blocked ? [] : array_map(fn (array $line) => self::food(['is_added_after_cooking' => false] + $line, $codes, $servings), $lines);

        $amounts = $partial = $filled = [];
        foreach ($codes as $code) {
            $given = array_filter(array_map(fn (IngredientShare $food) => $food->amounts[$code], $foods), fn (?float $amount) => $amount !== null);
            $amounts[$code] = $given === [] ? null : array_sum($given);
            if ($given !== [] && count($given) < count($foods)) {
                $partial[$code] = true;
            }
            foreach ($foods as $food) {
                if (isset($food->filled[$code])) {
                    $filled[$code] ??= $food->filled[$code];
                }
            }
        }
        $raw = array_sum(array_column($lines, 'grams')) / $servings;
        $grams = array_sum(array_map(fn (array $line) => (float) ($line['weighs'] ?? $line['grams']), $lines)) / $servings;

        return new IngredientShare(
            name: $lines[0]['label'],
            form: null,
            source: null,
            grams: $blocked ? null : $grams,
            rawGrams: ! $blocked && abs($raw - $grams) >= 0.005 ? $raw : null,
            problem: $blocked ? ($lines[0]['problem'] ?? '') : null,
            after: (bool) $lines[0]['is_added_after_cooking'],
            preparation: true,
            amounts: $amounts,
            partial: $partial,
            filled: $filled,
            foods: $foods,
        );
    }

    /**
     * Among two rows or more: a dish of one food has nothing to compare.
     *
     * @param  list<IngredientShare>  $rows
     * @param  array<int, string>  $codes
     * @return array<string, int>
     */
    private static function top(array $rows, array $codes): array
    {
        if (count(array_filter($rows, fn (IngredientShare $row) => $row->grams !== null)) < 2) {
            return [];
        }

        $top = [];
        foreach ($codes as $code) {
            $most = 0.0;
            foreach ($rows as $i => $row) {
                if (($row->amounts[$code] ?? 0) > $most) {
                    [$most, $top[$code]] = [$row->amounts[$code], $i];
                }
            }
        }

        return $top;
    }
}
