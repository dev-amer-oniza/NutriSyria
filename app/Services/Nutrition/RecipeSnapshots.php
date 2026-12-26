<?php

namespace App\Services\Nutrition;

use App\Models\FoodPortion;
use App\Models\FoodSourceRecord;
use App\Models\MeasureUnit;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use Illuminate\Database\Eloquent\Collection;

/**
 * A recipe as it is written now, in plain values and in the owner's words: its rows, how many it
 * makes and weighs, and what its preparations are made of. One is kept with every approval
 * (product_recipes.approved_recipe), so whoever approves sees what changed since (RecipeDiff); and
 * its version tells whether a page still shows the recipe it was opened on. The dish's allergens are
 * part of it: whoever approves signs them too, and neither page writes over the other's answer.
 *
 * @phpstan-type Line array{key: string, ref: string, food: string, form: ?string, amount: float, unit: string, size: ?string, after: bool}
 * @phpstan-type Prep array{name: string, weight: ?float, lines: list<Line>}
 * @phpstan-type Snapshot array{sold: string, servings: float, weight: ?float, lines: list<Line>, allergens?: list<string>|null, preparations: array<int|string, Prep>}
 */
final class RecipeSnapshots
{
    /** What a row of a recipe, or of a preparation, is read with. */
    private const ROWS = ['ingredientRecord:id,food_id,food_form_id', 'ingredientRecord.food:id,name_ar', 'ingredientRecord.foodForm:id,name_ar', 'measureUnit', 'foodPortion'];

    /**
     * Read from the database, whatever is loaded on the products: a fixed number of queries.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, Snapshot> by product id; a product with no recipe row is left out
     */
    public function of(Collection $products): array
    {
        $recipes = ProductRecipe::query()->whereIn('product_id', $products->modelKeys())->with([
            'product:id,brand_id,allergens',
            ...array_map(fn (string $row) => "ingredients.{$row}", self::ROWS),
            ...array_map(fn (string $row) => "ingredients.preparation.ingredients.{$row}", self::ROWS),
        ])->get();

        $out = [];
        foreach ($recipes as $recipe) {
            $preparations = [];
            foreach ($recipe->ingredients as $line) {
                if ($line->preparation instanceof Preparation && (int) $line->preparation->brand_id !== (int) $recipe->product->brand_id) {
                    // Another restaurant's is never read, as in the calculation (RecipeDraft::$brandId).
                    $line->setRelation('preparation', null);
                }
                if ($line->preparation instanceof Preparation) {
                    $preparations[(int) $line->preparation->id] = self::made($line->preparation);
                }
            }
            $out[(int) $recipe->product_id] = [
                'sold' => $recipe->serving_unit->value,
                'servings' => (float) $recipe->servings,
                'weight' => self::number($recipe->weight_after_cooking_g),
                'lines' => $recipe->ingredients->map(self::line(...))->values()->all(),
                'allergens' => $recipe->product->allergens,
                'preparations' => $preparations,
            ];
        }

        return $out;
    }

    /** @return Snapshot|null */
    public function one(Product $product): ?array
    {
        return $this->of(new Collection([$product]))[(int) $product->getKey()] ?? null;
    }

    /**
     * One preparation on its own, as it is now.
     *
     * @return Prep
     */
    public function preparation(Preparation $preparation): array
    {
        $fresh = Preparation::query()->with(array_map(fn (string $row) => "ingredients.{$row}", self::ROWS))->findOrFail($preparation->getKey());

        return self::made($fresh);
    }

    /**
     * A short mark of this very recipe: another amount, row, weight or preparation gives another.
     *
     * @param  Snapshot|Prep|null  $snapshot
     * @param  bool  $rowsOnly  leave out what its preparations are made of: they are written on their own page
     */
    public static function version(?array $snapshot, bool $rowsOnly = false): string
    {
        if ($rowsOnly && $snapshot !== null) {
            unset($snapshot['preparations']);
        }

        return $snapshot === null ? '' : substr(hash('sha256', (string) json_encode($snapshot)), 0, 16);
    }

    /** @return Prep */
    private static function made(Preparation $preparation): array
    {
        return [
            'name' => (string) $preparation->name,
            'weight' => self::number($preparation->weight_after_g),
            'lines' => $preparation->ingredients->map(self::line(...))->values()->all(),
        ];
    }

    /** @return Line */
    private static function line(ProductRecipeIngredient|PreparationIngredient $line): array
    {
        $preparation = $line instanceof ProductRecipeIngredient && $line->preparation instanceof Preparation ? $line->preparation : null;
        $record = $line->ingredientRecord;
        $unit = $line->measureUnit;
        $portion = $line->foodPortion;

        return [
            // The same row in two readings: a preparation, or a food in one form, whatever its name now.
            'key' => $preparation ? "p{$preparation->id}" : ($record instanceof FoodSourceRecord ? "{$record->food_id}|{$record->food_form_id}" : ''),
            // Where its numbers come from: another source's record for the same food is told too.
            'ref' => $preparation ? "p{$preparation->id}" : "r{$line->food_source_record_id}",
            'food' => $preparation ? (string) $preparation->name : (string) ($record instanceof FoodSourceRecord ? $record->food?->name_ar : ''),
            'form' => $record instanceof FoodSourceRecord ? $record->foodForm?->name_ar : null,
            'amount' => (float) $line->amount,
            'unit' => match (true) {
                ! $unit instanceof MeasureUnit => '',
                $unit->code === 'g' => 'غ',
                $unit->code === 'kg' => 'كغ',
                default => (string) $unit->name_ar,
            },
            'size' => $portion instanceof FoodPortion ? $portion->description : null,
            'after' => $line instanceof ProductRecipeIngredient && $line->is_added_after_cooking,
        ];
    }

    private static function number(mixed $value): ?float
    {
        return $value !== null && (float) $value > 0 ? (float) $value : null;
    }
}
