<?php

namespace App\Services\Nutrition;

use App\Data\Nutrition\Made;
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
 * makes and weighs, what its preparations are made of, and what the restaurant's own products inside
 * those are (inside, by Made's keys, however deep). One is kept with every approval
 * (product_recipes.approved_recipe), so whoever approves sees what changed since (RecipeDiff); and
 * its version tells whether a page still shows the recipe it was opened on. The dish's allergens are
 * part of it: whoever approves signs them too, and neither page writes over the other's answer.
 *
 * @phpstan-type Line array{key: string, ref: string, food: string, form: ?string, amount: float, unit: string, size: ?string, after: bool}
 * @phpstan-type Prep array{name: string, weight: ?float, lines: list<Line>}
 * @phpstan-type Snapshot array{sold: string, servings: float, weight: ?float, lines: list<Line>, allergens?: list<string>|null, preparations: array<int|string, Prep>, inside?: array<string, Prep>}
 */
final class RecipeSnapshots
{
    /** What a row of a recipe is read with. */
    private const ROWS = ['ingredientRecord:id,food_id,food_form_id', 'ingredientRecord.food:id,name_ar', 'ingredientRecord.foodForm:id,name_ar', 'measureUnit', 'foodPortion'];

    /** And of a preparation, which may hold one of the restaurant's own products instead of a food. */
    private const PREPARATION_ROWS = [...self::ROWS, 'product:id,brand_id,name'];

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
            ...array_map(fn (string $row) => "ingredients.preparation.ingredients.{$row}", self::PREPARATION_ROWS),
        ])->get();

        $used = [];
        foreach ($recipes as $recipe) {
            foreach ($recipe->ingredients as $line) {
                if ($line->preparation instanceof Preparation && (int) $line->preparation->brand_id !== (int) $recipe->product->brand_id) {
                    // Another restaurant's is never read, as in the calculation (RecipeDraft::$brandId).
                    $line->setRelation('preparation', null);
                }
                if ($line->preparation instanceof Preparation) {
                    $used[] = $line->preparation;
                }
            }
        }
        $inside = $this->inside($used);

        $out = [];
        foreach ($recipes as $recipe) {
            $preparations = [];
            foreach ($recipe->ingredients as $line) {
                if ($line->preparation instanceof Preparation) {
                    $preparations[(int) $line->preparation->id] = self::made($line->preparation);
                }
            }
            $within = self::within($preparations, $inside);
            $out[(int) $recipe->product_id] = [
                'sold' => $recipe->serving_unit->value,
                'servings' => (float) $recipe->servings,
                'weight' => self::number($recipe->weight_after_cooking_g),
                'lines' => $recipe->ingredients->map(self::line(...))->values()->all(),
                'allergens' => $recipe->product->allergens,
                'preparations' => $preparations,
                ...($within === [] ? [] : ['inside' => $within]),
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
        $fresh = Preparation::query()->with(array_map(fn (string $row) => "ingredients.{$row}", self::PREPARATION_ROWS))->findOrFail($preparation->getKey());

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
            unset($snapshot['preparations'], $snapshot['inside']);
        }

        return $snapshot === null ? '' : substr(hash('sha256', (string) json_encode($snapshot)), 0, 16);
    }

    /**
     * The restaurant's own products inside these preparations, and what is inside those, level by
     * level: only of the preparation's own brand, as in the calculation. No query where there is none.
     *
     * @param  list<Preparation>  $preparations
     * @return array<string, Prep> by key
     */
    private function inside(array $preparations): array
    {
        $out = [];
        while ($preparations !== []) {
            $wanted = [];
            foreach ($preparations as $preparation) {
                foreach ($preparation->ingredients as $line) {
                    if ($line->product_id && ! isset($out[Made::key(Made::PRODUCT, (int) $line->product_id)])) {
                        $wanted[(int) $line->product_id] = (int) $preparation->brand_id;
                    }
                }
            }
            $preparations = [];
            foreach ($wanted === [] ? [] : Product::query()->whereKey(array_keys($wanted))->with([
                ...array_map(fn (string $row) => "recipe.ingredients.{$row}", self::ROWS),
                ...array_map(fn (string $row) => "recipe.ingredients.preparation.ingredients.{$row}", self::PREPARATION_ROWS),
            ])->get(['id', 'brand_id', 'name']) as $product) {
                if ((int) $product->brand_id !== $wanted[(int) $product->id]) {
                    continue;
                }
                $lines = $product->recipe->ingredients ?? new Collection;
                foreach ($lines as $line) {
                    if ($line->preparation instanceof Preparation && (int) $line->preparation->brand_id !== (int) $product->brand_id) {
                        $line->setRelation('preparation', null);
                    }
                    if ($line->preparation instanceof Preparation) {
                        $out[Made::key(Made::PREPARATION, (int) $line->preparation->id)] = self::made($line->preparation);
                        $preparations[] = $line->preparation;
                    }
                }
                $out[Made::key(Made::PRODUCT, (int) $product->id)] = [
                    'name' => (string) $product->name,
                    'weight' => self::number($product->recipe?->weight_after_cooking_g),
                    // On top or cooked in, all of it is in the grams a preparation takes.
                    'lines' => array_values($lines->map(fn (ProductRecipeIngredient $line) => ['after' => false] + self::line($line))->all()),
                ];
            }
        }

        return $out;
    }

    /**
     * Of those, the ones these preparations lead to.
     *
     * @param  array<int, Prep>  $preparations
     * @param  array<string, Prep>  $inside
     * @return array<string, Prep>
     */
    private static function within(array $preparations, array $inside): array
    {
        $out = [];
        $next = $inside === [] ? [] : array_values($preparations);
        while ($made = array_pop($next)) {
            foreach ($made['lines'] as $line) {
                if (isset($inside[$line['ref']]) && ! isset($out[$line['ref']])) {
                    $next[] = $out[$line['ref']] = $inside[$line['ref']];
                }
            }
        }
        ksort($out);

        // One the recipe uses itself is among its preparations already: a change to it is told once.
        return array_filter($out, fn (string $key) => ! isset($preparations[Made::id(Made::PREPARATION, $key)]), ARRAY_FILTER_USE_KEY);
    }

    /** @return Prep */
    private static function made(Preparation $preparation): array
    {
        return [
            'name' => (string) $preparation->name,
            'weight' => self::number($preparation->weight_after_g),
            'lines' => $preparation->ingredients->map(function (PreparationIngredient $line) use ($preparation): array {
                if ($line->product instanceof Product && (int) $line->product->brand_id !== (int) $preparation->brand_id) {
                    $line->setRelation('product', null);
                }

                return self::line($line);
            })->values()->all(),
        ];
    }

    /** @return Line */
    private static function line(ProductRecipeIngredient|PreparationIngredient $line): array
    {
        // A preparation in a recipe, or one of the restaurant's own products in a preparation.
        $made = $line instanceof ProductRecipeIngredient ? $line->preparation : $line->product;
        $key = match (true) {
            $made instanceof Preparation => Made::key(Made::PREPARATION, (int) $made->id),
            $made instanceof Product => Made::key(Made::PRODUCT, (int) $made->id),
            default => null,
        };
        $record = $line->ingredientRecord;
        $unit = $line->measureUnit;
        $portion = $line->foodPortion;

        return [
            // The same row in two readings: what the restaurant made, or a food in one form, whatever its name now.
            'key' => $key ?? ($record instanceof FoodSourceRecord ? "{$record->food_id}|{$record->food_form_id}" : ''),
            // Where its numbers come from: another source's record for the same food is told too.
            'ref' => $key ?? "r{$line->food_source_record_id}",
            'food' => $made !== null ? (string) $made->name : (string) ($record instanceof FoodSourceRecord ? $record->food?->name_ar : ''),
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
