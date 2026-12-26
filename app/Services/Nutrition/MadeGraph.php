<?php

namespace App\Services\Nutrition;

use App\Data\Nutrition\Made;
use App\Data\Nutrition\RecipeLine;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;

/**
 * What a brand makes out of what it makes: a product uses its preparations and its other products,
 * and a preparation may be made of its products. Read level by level, so the number of queries
 * follows how deep it goes (one level for nearly every recipe), never how many recipes there are.
 */
final class MadeGraph
{
    /**
     * Everything these lines are made of, at any depth, each only from these brands: another
     * restaurant's is not read at all (MadeOpener then answers as if it did not exist).
     *
     * @param  list<RecipeLine>  $lines
     * @param  list<int>  $brandIds
     * @param  array<int, array{weight: ?float, lines: list<RecipeLine>}>  $typed  preparations by id, read as they are being written rather than as saved
     * @return array<string, Made> by key
     */
    public function inside(array $lines, array $brandIds, array $typed = []): array
    {
        $made = $asked = [];
        while (($keys = array_diff(self::keysOf($lines), $asked)) !== []) {
            array_push($asked, ...$keys);
            $found = [...$this->preparations(self::ids(Made::PREPARATION, $keys), $brandIds, $typed), ...$this->products(self::ids(Made::PRODUCT, $keys), $brandIds)];
            $lines = [];
            foreach ($found as $one) {
                $made[$one->key] = $one;
                array_push($lines, ...$one->lines);
            }
        }

        return $made;
    }

    /**
     * Everything made with these, at any depth: a change to one of them moves all of it, and none
     * of it may become a part of them (it would be inside itself).
     *
     * @param  list<int>  $preparationIds
     * @param  list<int>  $productIds
     * @return array{preparations: list<int>, products: list<int>} without the ones asked about
     */
    public function uses(array $preparationIds, array $productIds = []): array
    {
        $seen = ['preparations' => [], 'products' => []];
        [$preparations, $products] = [$preparationIds, $productIds];
        while ($preparations !== [] || $products !== []) {
            $meals = ProductRecipe::query()
                ->whereIn('id', ProductRecipeIngredient::query()->madeWith($preparations, $products)->select('product_recipe_id'))
                ->pluck('product_id')->map(fn ($id) => (int) $id)->all();
            $with = $products === [] ? [] : PreparationIngredient::query()->whereIn('product_id', $products)
                ->distinct()->pluck('preparation_id')->map(fn ($id) => (int) $id)->all();

            $products = array_values(array_diff($meals, $seen['products'], $productIds));
            $preparations = array_values(array_diff($with, $seen['preparations'], $preparationIds));
            array_push($seen['products'], ...$products);
            array_push($seen['preparations'], ...$preparations);
        }

        return $seen;
    }

    /**
     * @param  list<int>  $ids
     * @param  list<int>  $brandIds
     * @param  array<int, array{weight: ?float, lines: list<RecipeLine>}>  $typed
     * @return list<Made>
     */
    private function preparations(array $ids, array $brandIds, array $typed): array
    {
        return $ids === [] ? [] : array_values(Preparation::with('ingredients')->whereIn('brand_id', $brandIds)->whereKey($ids)->get()
            ->map(fn (Preparation $preparation) => new Made(
                key: Made::key(Made::PREPARATION, (int) $preparation->id),
                brandId: (int) $preparation->brand_id,
                name: (string) $preparation->name,
                weight: isset($typed[(int) $preparation->id]) ? $typed[(int) $preparation->id]['weight'] : self::weight($preparation->weight_after_g),
                lines: $typed[(int) $preparation->id]['lines'] ?? array_values($preparation->ingredients->map(self::line(...))->all()),
            ))->all());
    }

    /**
     * @param  list<int>  $ids
     * @param  list<int>  $brandIds
     * @return list<Made>
     */
    private function products(array $ids, array $brandIds): array
    {
        return $ids === [] ? [] : array_values(Product::with('recipe.ingredients')->whereIn('brand_id', $brandIds)->whereKey($ids)->get(['id', 'brand_id', 'name'])
            ->map(fn (Product $product) => new Made(
                key: Made::key(Made::PRODUCT, (int) $product->id),
                brandId: (int) $product->brand_id,
                name: (string) $product->name,
                weight: self::weight($product->recipe?->weight_after_cooking_g),
                lines: array_values($product->recipe?->ingredients->map(self::line(...))->all() ?? []),
            ))->all());
    }

    /** A saved row of a product's recipe or of a preparation, as the analysis reads it. */
    public static function line(ProductRecipeIngredient|PreparationIngredient $row): RecipeLine
    {
        $of = fn (string $column): ?int => $row->getAttribute($column) !== null ? (int) $row->getAttribute($column) : null;

        return new RecipeLine(
            recordId: (int) $row->food_source_record_id,
            unitId: (int) $row->measure_unit_id,
            amount: (float) $row->amount,
            portionId: $of('food_portion_id'),
            addedAfterCooking: $row instanceof ProductRecipeIngredient && $row->is_added_after_cooking,
            preparationId: $row instanceof ProductRecipeIngredient ? $of('preparation_id') : null,
            productId: $of($row instanceof ProductRecipeIngredient ? 'ingredient_product_id' : 'product_id'),
        );
    }

    /**
     * @param  list<RecipeLine>  $lines
     * @return list<string>
     */
    private static function keysOf(array $lines): array
    {
        return array_values(array_unique(array_filter(array_map(fn (RecipeLine $line) => $line->madeKey(), $lines))));
    }

    /**
     * @param  array<string>  $keys
     * @return list<int>
     */
    private static function ids(string $kind, array $keys): array
    {
        return array_values(array_filter(array_map(fn (string $key) => Made::id($kind, $key), $keys)));
    }

    private static function weight(mixed $grams): ?float
    {
        return $grams !== null && (float) $grams > 0 ? (float) $grams : null;
    }
}
