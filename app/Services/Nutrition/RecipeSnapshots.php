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
 * makes and weighs, what its preparations are made of, and what the restaurant's own products in it
 * or in those are (inside, by Made's keys, however deep). One is kept with every approval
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

    /** A product's recipe may hold another product, or a preparation. */
    private const PRODUCT_ROWS = [...self::ROWS, 'ingredientProduct:id,brand_id,name'];

    /**
     * Read from the database, whatever is loaded on the products: a fixed number of queries.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, Snapshot> by product id; a product with no recipe row is left out
     */
    public function of(Collection $products): array
    {
        $recipes = ProductRecipe::query()->whereIn('product_id', $products->modelKeys())
            ->with(['product:id,brand_id,allergens', ...self::recipeRows()])->get();

        $made = [[], []];
        foreach ($recipes as $recipe) {
            $made = self::add($made, self::own($recipe->ingredients, (int) $recipe->product->brand_id));
        }
        $inside = $this->inside(...$made);

        $out = [];
        foreach ($recipes as $recipe) {
            $lines = array_values($recipe->ingredients->map(self::line(...))->all());
            $preparations = [];
            foreach ($recipe->ingredients as $line) {
                if ($line->preparation instanceof Preparation) {
                    $preparations[(int) $line->preparation->id] = self::made($line->preparation);
                }
            }
            $within = self::within($lines, $preparations, $inside);
            $out[(int) $recipe->product_id] = [
                'sold' => $recipe->serving_unit->value,
                'servings' => (float) $recipe->servings,
                'weight' => self::number($recipe->weight_after_cooking_g),
                'lines' => $lines,
                'allergens' => $recipe->product->allergens,
                'preparations' => $preparations,
                ...($within === [] ? [] : ['inside' => $within]),
            ];
        }

        return $out;
    }

    /**
     * What the restaurant made itself on the rows of this recipe: its preparations, then its products.
     *
     * @param  Snapshot|null  $snapshot
     * @return array<string, Prep> by key
     */
    public static function madeIn(?array $snapshot): array
    {
        $preparations = $products = [];
        foreach ($snapshot['lines'] ?? [] as $line) {
            if (($id = Made::id(Made::PREPARATION, $line['ref'])) !== null) {
                $preparations[$line['ref']] = $snapshot['preparations'][$id];
            } elseif (isset($snapshot['inside'][$line['ref']])) {
                $products[$line['ref']] = $snapshot['inside'][$line['ref']];
            }
        }

        return $preparations + $products;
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

    /** @return list<string> the relations a product's recipe is read with */
    private static function recipeRows(string $recipe = ''): array
    {
        return [
            ...array_map(fn (string $row) => "{$recipe}ingredients.{$row}", self::PRODUCT_ROWS),
            ...array_map(fn (string $row) => "{$recipe}ingredients.preparation.ingredients.{$row}", self::PREPARATION_ROWS),
        ];
    }

    /**
     * What the restaurant made itself on these rows of its product's recipe. Another restaurant's is
     * taken off the row and never read, as in the calculation (RecipeDraft::$brandId).
     *
     * @param  Collection<int, ProductRecipeIngredient>  $lines
     * @return array{list<Preparation>, array<int, int>} its preparations, and its brand by the id of each product
     */
    private static function own(Collection $lines, int $brandId): array
    {
        $preparations = $products = [];
        foreach ($lines as $line) {
            foreach (['preparation', 'ingredientProduct'] as $relation) {
                $one = $line->getRelation($relation);
                if ($one !== null && (int) $one->getAttribute('brand_id') !== $brandId) {
                    $line->setRelation($relation, null);
                }
            }
            if ($line->preparation instanceof Preparation) {
                $preparations[] = $line->preparation;
            }
            if ($line->ingredientProduct instanceof Product) {
                $products[(int) $line->ingredientProduct->id] = $brandId;
            }
        }

        return [$preparations, $products];
    }

    /**
     * @param  array{list<Preparation>, array<int, int>}  $made
     * @param  array{list<Preparation>, array<int, int>}  $more
     * @return array{list<Preparation>, array<int, int>}
     */
    private static function add(array $made, array $more): array
    {
        return [[...$made[0], ...$more[0]], $made[1] + $more[1]];
    }

    /**
     * These products, those inside these preparations, and what is inside each of them, level by
     * level: only of the brand of what holds them, as in the calculation. No query where there is none.
     *
     * @param  list<Preparation>  $preparations
     * @param  array<int, int>  $products  brand id by product id
     * @return array<string, Prep> by key
     */
    private function inside(array $preparations, array $products): array
    {
        $out = [];
        while (true) {
            foreach ($preparations as $preparation) {
                foreach ($preparation->ingredients as $line) {
                    if ($line->product_id) {
                        $products[(int) $line->product_id] ??= (int) $preparation->brand_id;
                    }
                }
            }
            $wanted = array_filter($products, fn (int $id) => ! isset($out[Made::key(Made::PRODUCT, $id)]), ARRAY_FILTER_USE_KEY);
            if ($wanted === []) {
                return $out;
            }

            $next = [[], []];
            foreach (Product::query()->whereKey(array_keys($wanted))->with(self::recipeRows('recipe.'))->get(['id', 'brand_id', 'name']) as $product) {
                if ((int) $product->brand_id !== $wanted[(int) $product->id]) {
                    continue;
                }
                $lines = $product->recipe->ingredients ?? new Collection;
                $own = self::own($lines, (int) $product->brand_id);
                foreach ($own[0] as $preparation) {
                    $out[Made::key(Made::PREPARATION, (int) $preparation->id)] = self::made($preparation);
                }
                $out[Made::key(Made::PRODUCT, (int) $product->id)] = [
                    'name' => (string) $product->name,
                    'weight' => self::number($product->recipe?->weight_after_cooking_g),
                    // On top or cooked in, all of it is in the grams another recipe takes.
                    'lines' => array_values($lines->map(fn (ProductRecipeIngredient $line) => ['after' => false] + self::line($line))->all()),
                ];
                $next = self::add($next, $own);
            }
            [$preparations, $products] = $next;
        }
    }

    /**
     * Of those, the ones a recipe leads to: from its own rows, and from its preparations.
     *
     * @param  list<Line>  $lines
     * @param  array<int, Prep>  $preparations
     * @param  array<string, Prep>  $inside
     * @return array<string, Prep>
     */
    private static function within(array $lines, array $preparations, array $inside): array
    {
        $out = [];
        $next = $inside === [] ? [] : [$lines, ...array_column($preparations, 'lines')];
        while (($some = array_pop($next)) !== null) {
            foreach ($some as $line) {
                if (isset($inside[$line['ref']]) && ! isset($out[$line['ref']])) {
                    $out[$line['ref']] = $inside[$line['ref']];
                    $next[] = $inside[$line['ref']]['lines'];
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
        // Something the restaurant made itself: a preparation, or one of its products.
        $made = $line instanceof ProductRecipeIngredient ? $line->preparation ?? $line->ingredientProduct : $line->product;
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
