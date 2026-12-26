<?php

namespace Tests\Unit;

use App\Data\Nutrition\IngredientShare;
use App\Services\Nutrition\RecipeAnalysisResult;
use App\Services\Nutrition\RecipeBreakdown;
use App\Services\Nutrition\RecipeCalculator;
use PHPUnit\Framework\TestCase;

/** «كل مكوّن شو فيه؟»: what each row gives to one unit sold, and that the rows are the total. */
class RecipeBreakdownTest extends TestCase
{
    private const DEFS = [
        ['id' => 1, 'code' => 'energy_kcal', 'name_ar' => 'الطاقة', 'unit' => 'kcal', 'is_core' => true, 'display_order' => 10],
        ['id' => 2, 'code' => 'fat_g', 'name_ar' => 'الدهون', 'unit' => 'g', 'is_core' => true, 'display_order' => 20],
        ['id' => 3, 'code' => 'sugar_g', 'name_ar' => 'السكريات', 'unit' => 'g', 'is_core' => true, 'display_order' => 30],
    ];

    /** @param  array<int, float|array{float, array<string, string>}>  $values  by nutrient id, with where it came from when not its own */
    private function line(int $row, string $label, ?float $grams, array $values, array $more = []): array
    {
        return ['row' => $row, 'label' => $label, 'food' => $label, 'form' => 'نيء', 'source' => 'USDA SR Legacy', 'grams' => $grams, 'is_added_after_cooking' => false,
            'nutrients' => array_map(fn ($value) => ['amount' => is_array($value) ? $value[0] : $value, 'unit' => 'g', ...(is_array($value) ? ['origin' => $value[1]] : [])], $values), ...$more];
    }

    private function recipe(array $lines, float $servings = 1): RecipeAnalysisResult
    {
        return (new RecipeCalculator)->calculate($lines, self::DEFS, null, 500, $servings);
    }

    public function test_the_rows_add_up_to_the_total_unrounded(): void
    {
        $result = $this->recipe([
            $this->line(0, 'برتقال', 100, [1 => 47, 2 => 0.12, 3 => 9.35]),
            $this->line(1, 'جوز', 15, [1 => 730, 2 => 69.74, 3 => 2.61]),
            $this->line(2, 'زيت', 7, [1 => 884, 2 => 100, 3 => 0]),
        ], 3);
        $rows = RecipeBreakdown::of($result)->rows;

        $this->assertSame(['برتقال', 'جوز', 'زيت'], array_column($rows, 'name'));
        $this->assertEqualsWithDelta(15 / 3, $rows[1]->grams, 1e-9);
        $this->assertEqualsWithDelta(730 * 0.15 / 3, $rows[1]->amounts['energy_kcal'], 1e-9);
        foreach ($result->perServing() as $total) {
            $this->assertEqualsWithDelta($total['amount'], array_sum(array_map(fn (IngredientShare $row) => $row->amounts[$total['nutrient']['code']], $rows)), 1e-5);
        }
        // Whoever brings most of each: shaded.
        $this->assertSame(['energy_kcal' => 1, 'fat_g' => 1, 'sugar_g' => 0], RecipeBreakdown::of($result)->top);
    }

    /** Boiled from 200 g down to 100 g, and 50 g of it used: its foods count for 100 g, it weighs 50. */
    public function test_a_preparation_is_one_row_with_its_foods_inside(): void
    {
        $of = ['preparation' => 7, 'food' => null];
        $rows = RecipeBreakdown::of($this->recipe([
            $this->line(0, 'عدس', 80, [1 => 100, 2 => 1, 3 => 2]),
            $this->line(1, 'كريمة', 60, [1 => 300, 2 => 1, 3 => 60], [...$of, 'food' => 'تمر', 'weighs' => 30]),
            $this->line(1, 'كريمة', 40, [1 => 200, 2 => 20], [...$of, 'food' => 'حليب', 'weighs' => 20]),
        ], 2))->rows;

        $this->assertCount(2, $rows);
        $cream = $rows[1];
        $this->assertTrue($cream->preparation);
        $this->assertSame('كريمة', $cream->name);
        $this->assertEqualsWithDelta(25, $cream->grams, 1e-9);
        $this->assertEqualsWithDelta(50, $cream->rawGrams, 1e-9);
        $this->assertEqualsWithDelta((180 + 80) / 2, $cream->amounts['energy_kcal'], 1e-9);
        $this->assertSame(['تمر', 'حليب'], array_column($cream->foods, 'name'));
        $this->assertEqualsWithDelta(90, $cream->foods[0]->amounts['energy_kcal'], 1e-9);
        // The milk's sugar is not known: the preparation has at least the dates'.
        $this->assertSame(['sugar_g' => true], $cream->partial);
        $this->assertNull($cream->foods[1]->amounts['sugar_g']);
        $this->assertNull($rows[0]->rawGrams);
    }

    public function test_what_no_source_gives_is_unknown_not_zero(): void
    {
        $breakdown = RecipeBreakdown::of($this->recipe([
            $this->line(0, 'عدس', 100, [1 => 100, 2 => 1, 3 => 2]),
            $this->line(1, 'زيت', 10, [1 => 900, 2 => 100]),
        ]));

        $this->assertNull($breakdown->rows[1]->amounts['sugar_g']);
        $this->assertSame(['زيت'], $breakdown->unknown(['energy_kcal', 'sugar_g']));
        $this->assertSame([], $breakdown->unknown(['energy_kcal', 'fat_g']));
        $this->assertSame(0, $breakdown->top['sugar_g']);
    }

    public function test_it_says_what_was_borrowed_and_what_was_worked_out(): void
    {
        $breakdown = RecipeBreakdown::of($this->recipe([
            $this->line(0, 'جوز', 10, [1 => 700, 2 => 60, 3 => [2.6, ['type' => 'borrowed', 'source' => 'USDA SR Legacy']]]),
            $this->line(1, 'حليب', 10, [1 => [60, ['type' => 'computed']], 2 => 3, 3 => 5]),
        ]));

        $this->assertSame(['جوز' => ['USDA SR Legacy' => ['sugar_g']]], $breakdown->borrowed(['energy_kcal', 'sugar_g']));
        $this->assertSame([], $breakdown->borrowed(['energy_kcal']));
        $this->assertSame(['حليب'], $breakdown->computed());
    }

    public function test_a_row_that_cannot_be_weighed_counts_for_nothing_and_says_why(): void
    {
        $breakdown = RecipeBreakdown::of($this->recipe([
            $this->line(0, 'عدس', 100, [1 => 100]),
            $this->line(1, 'رز', null, [1 => 350], ['problem' => 'ما منعرف وزن الكوب']),
        ]));

        $this->assertSame('ما منعرف وزن الكوب', $breakdown->rows[1]->problem);
        $this->assertNull($breakdown->rows[1]->grams);
        $this->assertNull($breakdown->rows[1]->amounts['energy_kcal']);
        // Nothing to compare the lentils with.
        $this->assertSame([], $breakdown->top);
        $this->assertSame(['عدس'], $breakdown->unknown(['fat_g']));
    }
}
