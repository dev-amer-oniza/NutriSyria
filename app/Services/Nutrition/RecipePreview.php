<?php

namespace App\Services\Nutrition;

use App\Data\Nutrition\RecipeDraft;
use App\Data\Nutrition\RecipeLine;
use App\Enums\ServingUnit;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\IngredientRows;
use Throwable;

/**
 * The live summary beside the product form: what one plate holds so far, from the rows typed
 * on the page (not saved yet). The same calculation as the analysis page (analyzeDraft), so
 * the owner sees at once what a missing row or weight changes. Never official: the nutritionist
 * approves the saved recipe.
 */
class RecipePreview
{
    private const SHOWN = ['energy_kcal', 'protein_g', 'carbohydrate_g', 'fat_g'];

    public function __construct(private readonly RecipeAnalysisService $analysis) {}

    /**
     * @param  array<string, mixed>|null  $recipe  the form's "recipe" state (servings, weight, ingredients)
     * @return array{rows: int, complete: int, unconverted: list<string>, servings: float, hasWeight: bool, unit: ServingUnit, grams: ?float, impossible: ?string, preparation: ?string, perServing: array<string, ?float>, all: list<array{code: string, name: string, unit: string, amount: ?float, partial: list<string>}>}
     */
    public function of(?array $recipe): array
    {
        [$rows, $lines] = self::typed($recipe['ingredients'] ?? []);

        $servings = (float) ($recipe['servings'] ?? 1);
        $servings = $servings > 0 ? $servings : 1.0;
        $weight = (float) ($recipe['weight_after_cooking_g'] ?? 0);
        $unit = $recipe['serving_unit'] ?? null;
        $empty = ['rows' => $rows, 'complete' => count($lines), 'unconverted' => [], 'servings' => $servings,
            'hasWeight' => $weight > 0,
            'unit' => $unit instanceof ServingUnit ? $unit : (ServingUnit::tryFrom((string) $unit) ?? ServingUnit::Plate),
            'grams' => $weight > 0 ? $weight / $servings : null,
            'impossible' => null, 'preparation' => null, 'perServing' => array_fill_keys(self::SHOWN, null), 'all' => []];

        if ($lines === []) {
            return $empty;
        }

        try {
            $result = $this->analysis->analyzeDraft(new RecipeDraft($lines, $servings, null, $weight > 0 ? $weight : null));
        } catch (Throwable) {
            return $empty;
        }

        $perServing = array_fill_keys(self::SHOWN, null);
        $all = [];
        foreach ($result->perServing() as $row) {
            $code = $row['nutrient']['code'];
            $all[] = ['code' => $code, 'name' => $row['nutrient']['name_ar'], 'unit' => $row['nutrient']['unit'],
                'amount' => $row['amount'], 'partial' => $row['amount'] === null ? [] : array_values(array_unique($row['missing_from']))];
            if (in_array($code, self::SHOWN, true)) {
                $perServing[$code] = $row['amount'];
            }
        }

        $impossible = $result->impossible($empty['unit']);

        return [...$empty, 'unconverted' => array_column($result->unconvertedIngredients, 'label'), 'impossible' => $impossible,
            // The preparation to correct, when the mistake is its own and not this meal's.
            'preparation' => $impossible !== null ? ($result->impossiblePreparation()['name'] ?? null) : null, 'perServing' => $perServing, 'all' => $all];
    }

    /**
     * What a preparation holds, live on its page (تحضيراتي): all of it, as a product made of all of
     * it shows, and per 100 g of its weight once made (or of its foods' sum). Products count it
     * through their own analysis.
     *
     * @param  array<string, mixed>|null  $state  the form's state (ingredients, weight_after_g)
     * @return array{rows: int, complete: int, unconverted: list<string>, whole: array<string, ?float>, per100g: array<string, ?float>, grams: ?float, holds: ?float}
     */
    public function per100g(?array $state): array
    {
        [$rows, $lines] = self::typed($state['ingredients'] ?? [], withPreparations: false);
        $weight = (float) ($state['weight_after_g'] ?? 0);
        $none = array_fill_keys(self::SHOWN, null);
        $empty = ['rows' => $rows, 'complete' => count($lines), 'unconverted' => [], 'whole' => $none, 'per100g' => $none, 'grams' => null, 'holds' => null];
        if ($lines === []) {
            return $empty;
        }

        try {
            $result = $this->analysis->analyzeDraft(new RecipeDraft($lines, 1, null, $weight > 0 ? $weight : null));
        } catch (Throwable) {
            return $empty;
        }

        return [...$empty, 'unconverted' => array_column($result->unconvertedIngredients, 'label'),
            'whole' => self::shown($result->perServing()),
            'per100g' => self::shown($weight > 0 ? $result->per100gAfterCooking() : $result->per100gRaw()),
            'grams' => $weight > 0 ? $weight : $result->gramsTotal,
            // Its foods hold more than the weight typed for it: the grams it cannot weigh less than.
            'holds' => $weight > 0 && RecipeAnalysisResult::cannotHold($weight, $result->macros()) ? $result->macros() : null];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, ?float> the four on the page, by code
     */
    private static function shown(array $rows): array
    {
        $amounts = array_fill_keys(self::SHOWN, null);
        foreach ($rows as $row) {
            if (in_array($row['nutrient']['code'] ?? null, self::SHOWN, true)) {
                $amounts[$row['nutrient']['code']] = $row['amount'];
            }
        }

        return $amounts;
    }

    /**
     * A preparation as it is being written, for the meals that use it (RecipeAnalysisService::analyzeMany).
     *
     * @param  array<string, mixed>|null  $state  the form's state (ingredients, weight_after_g)
     * @return array{weight: ?float, lines: list<RecipeLine>}
     */
    public static function preparation(?array $state): array
    {
        $weight = (float) ($state['weight_after_g'] ?? 0);

        return ['weight' => $weight > 0 ? $weight : null, 'lines' => self::typed($state['ingredients'] ?? [], withPreparations: false)[1]];
    }

    /**
     * The rows typed on the page: how many there are, and those complete enough to count.
     *
     * @return array{int, list<RecipeLine>}
     */
    private static function typed(mixed $state, bool $withPreparations = true): array
    {
        $rows = array_filter((array) $state, is_array(...));
        $lines = [];
        foreach ($rows as $row) {
            if (empty($row['food_source_record_id']) || empty($row['measure_unit_id']) || (float) ($row['amount'] ?? 0) <= 0) {
                continue;
            }
            $preparation = $withPreparations ? IngredientRows::preparationId($row['food_source_record_id']) : null;
            $lines[] = new RecipeLine(
                recordId: $preparation ? 0 : (int) $row['food_source_record_id'],
                unitId: (int) $row['measure_unit_id'],
                amount: (float) $row['amount'],
                portionId: ! empty($row['food_portion_id']) ? (int) $row['food_portion_id'] : null,
                addedAfterCooking: (bool) ($row['is_added_after_cooking'] ?? false),
                preparationId: $preparation,
            );
        }

        return [count($rows), $lines];
    }
}
