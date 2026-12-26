<?php

namespace App\Services\Nutrition;

use App\Data\Nutrition\Made;
use App\Data\Nutrition\PreviewedRecipe;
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
     * @param  int|null  $brandId  whose preparations it may open (RecipeDraft): decided on the server, never typed
     * @param  bool  $lacksAllergens  the dish's own answer about them is not given yet
     */
    public function of(?array $recipe, ?int $brandId, bool $lacksAllergens = false): PreviewedRecipe
    {
        [$rows, $lines] = self::typed($recipe['ingredients'] ?? []);

        $servings = (float) ($recipe['servings'] ?? 1);
        $weight = (float) ($recipe['weight_after_cooking_g'] ?? 0);
        $unit = $recipe['serving_unit'] ?? null;
        $draft = new RecipeDraft($lines, $servings > 0 ? $servings : 1.0, null, $weight > 0 ? $weight : null, $brandId);

        try {
            $result = $lines === [] ? null : $this->analysis->analyzeDraft($draft);
        } catch (Throwable) {
            $result = null;
        }

        return new PreviewedRecipe(
            draft: $draft,
            unit: $unit instanceof ServingUnit ? $unit : (ServingUnit::tryFrom((string) $unit) ?? ServingUnit::Plate),
            unfinished: $rows - count($lines),
            result: $result,
            lacksAllergens: $lacksAllergens,
        );
    }

    /**
     * What a preparation holds, live on its page (تحضيراتي): all of it, as a product made of all of
     * it shows, and per 100 g of its weight once made (or of its foods' sum). Products count it
     * through their own analysis.
     *
     * @param  array<string, mixed>|null  $state  the form's state (ingredients, weight_after_g)
     * @param  int|null  $brandId  whose products it may open (RecipeDraft): decided on the server, never typed
     * @return array{rows: int, complete: int, unconverted: list<string>, unusable: list<string>, whole: array<string, ?float>, per100g: array<string, ?float>, grams: ?float, holds: ?float, impossible: ?string}
     */
    public function per100g(?array $state, ?int $brandId): array
    {
        [$rows, $lines] = self::typed($state['ingredients'] ?? []);
        $weight = (float) ($state['weight_after_g'] ?? 0);
        $none = array_fill_keys(self::SHOWN, null);
        $empty = ['rows' => $rows, 'complete' => count($lines), 'unconverted' => [], 'unusable' => [],
            'whole' => $none, 'per100g' => $none, 'grams' => null, 'holds' => null, 'impossible' => null];
        if ($lines === []) {
            return $empty;
        }

        try {
            $result = $this->analysis->analyzeDraft(new RecipeDraft($lines, 1, null, $weight > 0 ? $weight : null, $brandId));
        } catch (Throwable) {
            return $empty;
        }

        $own = array_filter($result->unconvertedIngredients, fn (array $line) => $line['made'] ?? false);

        return [...$empty,
            'unconverted' => array_column(array_diff_key($result->unconvertedIngredients, $own), 'label'),
            // One of the brand's own products: what is wrong is on its page, not on this row.
            'unusable' => array_values(array_unique(array_column($own, 'problem'))),
            'impossible' => $result->impossibleMade(),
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

        return ['weight' => $weight > 0 ? $weight : null, 'lines' => self::typed($state['ingredients'] ?? [])[1]];
    }

    /**
     * The rows typed on the page: how many were begun, and those complete enough to count. A row of
     * something the brand made names it by its key: a preparation in a recipe, a product in a
     * preparation.
     *
     * @return array{int, list<RecipeLine>}
     */
    private static function typed(mixed $state): array
    {
        $rows = array_filter((array) $state, fn ($row) => is_array($row) && ! IngredientRows::isBlank($row));
        $lines = [];
        foreach ($rows as $row) {
            if (empty($row['food_source_record_id']) || empty($row['measure_unit_id']) || (float) ($row['amount'] ?? 0) <= 0) {
                continue;
            }
            [$preparation, $product] = [Made::id(Made::PREPARATION, $row['food_source_record_id']), Made::id(Made::PRODUCT, $row['food_source_record_id'])];
            $lines[] = new RecipeLine(
                recordId: $preparation !== null || $product !== null ? 0 : (int) $row['food_source_record_id'],
                unitId: (int) $row['measure_unit_id'],
                amount: (float) $row['amount'],
                portionId: ! empty($row['food_portion_id']) ? (int) $row['food_portion_id'] : null,
                addedAfterCooking: (bool) ($row['is_added_after_cooking'] ?? false),
                preparationId: $preparation,
                productId: $product,
            );
        }

        return [count($rows), $lines];
    }
}
