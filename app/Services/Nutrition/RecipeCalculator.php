<?php

namespace App\Services\Nutrition;

/**
 * Pure calculation: no database, no Eloquent. Takes already-resolved numbers in, returns a
 * result out. This mirrors BundleValidator's split from BundleImporter — the math stays
 * testable without a database, and this same class serves BOTH brand product recipes and
 * (later) general dish recipes, since neither "Product" nor "Recipe" is known here at all.
 */
final class RecipeCalculator
{
    /**
     * @param  list<array{
     *     label: string,
     *     grams: ?float,
     *     weighs?: float,
     *     problem?: ?string,
     *     is_added_after_cooking: bool,
     *     nutrients: array<int, array{amount: float, unit: string, origin?: array{type: string, source?: string}}>,
     *     row?: int,
     *     preparation?: bool,
     *     food?: string,
     *     form?: ?string,
     *     source?: ?string,
     *     product?: bool,
     *     inside?: array{row: int, key: string, name: string, grams: float}|null,
     * }>  $ingredients  one entry per recipe line, nutrients keyed by nutrient_id,
     *     amount is the source's amount_per_100g (not yet scaled by grams). grams is null when
     *     the line could not be converted to grams; problem says why. weighs is what the line
     *     adds to the pan when that is not its grams: a preparation cooked down before it is used.
     *     The rest is not calculated with, only told again by RecipeBreakdown: the recipe's row the
     *     line belongs to (what the brand made has one a food: preparation, and product when it is
     *     one of its products), which food, form and source it is, and what else the brand made that
     *     it came inside (MadeOpener::open)
     * @param  list<array{id: int, code: string, name_ar: string, unit: string, is_core: bool, display_order: int}>  $nutrientDefs
     *                                                                                                                              every nutrient to report on, even ones no ingredient has a value for
     * @param  array{name: string, product: bool, per100g: float}|null  $impossibleMade  kept with the result (MadeOpener::impossible)
     */
    public function calculate(
        array $ingredients,
        array $nutrientDefs,
        ?float $weightBeforeCookingG,
        ?float $weightAfterCookingG,
        float $servings = 1,
        ?array $impossibleMade = null,
    ): RecipeAnalysisResult {
        $gramsBeforeCooking = 0.0;   // ingredients present before cooking starts
        $gramsTotal = 0.0;           // every ingredient, including those added after cooking
        $unconverted = [];           // lines with unknown grams: reported, never counted as zero
        $lineGrams = [];             // each ingredient's grams, as by_line groups them (step 6)

        foreach ($ingredients as $line) {
            if ($line['grams'] === null) {
                $unconverted[] = ['label' => $line['label'], 'problem' => $line['problem'] ?? null, ...(($line['preparation'] ?? false) ? ['made' => true] : [])];

                continue;
            }
            $weighs = (float) ($line['weighs'] ?? $line['grams']);
            $gramsTotal += $weighs;
            $key = $line['label'].($line['is_added_after_cooking'] ? '|after' : '');
            $lineGrams[$key] ??= ['label' => $line['label'], 'amount' => 0.0, 'after' => $line['is_added_after_cooking']];
            $lineGrams[$key]['amount'] += $weighs;
            if (! $line['is_added_after_cooking']) {
                $gramsBeforeCooking += $weighs;
            }
        }

        $totals = [];        // nutrient_id => ['amount' => float|null, 'missing_from' => string[]]
        foreach ($nutrientDefs as $def) {
            $sum = 0.0;
            $hasAnyValue = false;
            $missingFrom = [];
            $borrowed = [];   // ingredient label => data source the value was borrowed from
            $computed = [];   // ingredient labels whose energy was computed from its macronutrients
            $byLine = [];     // what each ingredient brings to the whole recipe ("من أين؟", step 4)

            foreach ($ingredients as $line) {
                if ($line['grams'] === null || $line['grams'] <= 0) {
                    continue;
                }
                $value = $line['nutrients'][$def['id']] ?? null;
                if ($value === null) {
                    $missingFrom[] = $line['label'];

                    continue;
                }
                $hasAnyValue = true;
                $part = ($line['grams'] / 100) * $value['amount'];
                $sum += $part;
                // One entry per ingredient, two lines of the same food added together; what is
                // added after cooking is told apart ("زيت الزيتون على الوجه").
                $key = $line['label'].($line['is_added_after_cooking'] ? '|after' : '');
                $byLine[$key] ??= ['label' => $line['label'], 'amount' => 0.0, 'after' => $line['is_added_after_cooking']];
                $byLine[$key]['amount'] += $part;

                match ($value['origin']['type'] ?? null) {
                    'borrowed' => $borrowed[$line['label']] = $value['origin']['source'] ?? '',
                    'computed' => $computed[] = $line['label'],
                    default => null,
                };
            }

            $totals[$def['id']] = [
                'nutrient' => $def,
                // No ingredient reported this nutrient at all: unknown, not zero.
                'amount' => $hasAnyValue ? round($sum, 6) : null,
                'missing_from' => $missingFrom,
                'borrowed' => $borrowed,
                'computed' => array_values(array_unique($computed)),
                'by_line' => array_values($byLine),
            ];
        }

        // Sanity check: do the ingredient weights roughly match the stated pre-cook weight?
        $weightWarning = null;
        if ($weightBeforeCookingG !== null && $weightBeforeCookingG > 0) {
            $diffPct = (($gramsBeforeCooking - $weightBeforeCookingG) / $weightBeforeCookingG) * 100;
            if (abs($diffPct) >= 10) {
                $weightWarning = sprintf(
                    'مجموع وزن المكونات قبل الطبخ (%.1f غ) يختلف عن الوزن المُدخَل (%.1f غ) بنسبة %.1f%%',
                    $gramsBeforeCooking,
                    $weightBeforeCookingG,
                    $diffPct,
                );
            }
        }

        return new RecipeAnalysisResult(
            totals: $totals,
            gramsBeforeCooking: $gramsBeforeCooking,
            gramsTotal: $gramsTotal,
            weightBeforeCookingG: $weightBeforeCookingG,
            weightAfterCookingG: $weightAfterCookingG,
            servings: $servings > 0 ? $servings : 1.0,
            weightWarning: $weightWarning,
            unconvertedIngredients: $unconverted,
            lineGrams: array_values($lineGrams),
            impossibleMade: $impossibleMade,
            ingredients: $ingredients,
        );
    }
}
