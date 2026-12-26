<?php

namespace App\Services\Site;

use App\Data\Nutrition\MealFacts;
use App\Enums\NutrientValueMethod;
use App\Enums\NutritionApprovalStatus;
use App\Enums\ServingUnit;
use App\Models\Brand;
use App\Models\FoodSourceRecord;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use App\Services\Import\ArabicNormalizer;
use App\Services\Nutrition\Contributions;
use App\Services\Nutrition\MadeGraph;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Meals shown on the public site. Only products whose official values are
 * approved by a nutritionist and still match the recipe (status Approved),
 * from active products of active brands.
 */
class MealCatalog
{
    public function __construct(
        private readonly PublicCatalogCache $cache,
        private readonly MadeGraph $graph,
    ) {}

    /**
     * Nutrient codes read for a meal: what cards show and what meals are judged on (the first
     * ten), then the rest of what a meal's page lists (config/site.php meal_values).
     */
    public const NUTRIENTS = [
        'energy_kcal', 'protein_g', 'carbohydrate_g', 'fat_g', 'fiber_g',
        'fat_sat_g', 'sugars_g', 'sodium_mg', 'iron_mg', 'calcium_mg',
        'fat_mono_g', 'fat_poly_g', 'cholesterol_mg',
        'potassium_mg', 'magnesium_mg', 'phosphorus_mg', 'zinc_mg',
        'vitamin_a_rae_ug', 'vitamin_c_mg', 'vitamin_d_ug', 'vitamin_e_mg', 'vitamin_k_ug',
        'thiamin_mg', 'riboflavin_mg', 'niacin_mg', 'vitamin_b6_mg', 'vitamin_b12_ug', 'folate_ug',
    ];

    /** Names of the four main values; the others come from config('site.meal_values'). */
    private const NAMES = [
        'energy_kcal' => ['السعرات', 'سعرة'], 'protein_g' => ['البروتين', 'غ'], 'carbohydrate_g' => ['الكربوهيدرات', 'غ'],
        'fat_g' => ['الدهون', 'غ'], 'fiber_g' => ['الألياف', 'غ'], 'fat_sat_g' => ['الدهون المشبعة', 'غ'],
        'fat_mono_g' => ['الدهون الأحادية', 'غ'], 'fat_poly_g' => ['الدهون المتعددة', 'غ'], 'sugars_g' => ['السكريات', 'غ'],
    ];

    /** @return array{0: string, 1: string} a nutrient's name and unit, for "من أين الدهون؟" */
    public static function nutrientName(string $code): array
    {
        if (isset(self::NAMES[$code])) {
            return self::NAMES[$code];
        }
        foreach (config('site.meal_values') as $group) {
            if (isset($group['values'][$code])) {
                return [$group['values'][$code][0], $group['values'][$code][1]];
            }
        }

        return [$code, ''];
    }

    /** Notes of a food record that stands in for a food USDA does not have start with this. */
    public const PROXY_NOTE_PREFIX = 'مقاربة';

    /**
     * The newest approved meals, as dish cards (site.components.dish-card).
     *
     * @return list<array<string, mixed>>
     */
    public function latest(int $limit = 8): array
    {
        return array_map(fn (MealFacts $meal) => $meal->card(), $this->meals($limit));
    }

    /**
     * Approved meals, newest approval first; optionally those whose name or restaurant
     * matches a search (Arabic spelling variants aside). Read from the shared cache.
     *
     * @return list<MealFacts>
     */
    public function meals(?int $limit = null, ?string $search = null): array
    {
        $meals = $this->all();

        if (filled($search)) {
            $term = ArabicNormalizer::normalize($search);
            $meals = array_values(array_filter($meals, fn (MealFacts $m) => str_contains(ArabicNormalizer::normalize($m->name), $term)
                || str_contains(ArabicNormalizer::normalize($m->brand), $term)));
        }

        return $limit ? array_slice($meals, 0, $limit) : $meals;
    }

    /** One public meal, or null (unapproved, changed since approval, or hidden). */
    public function find(int $id): ?MealFacts
    {
        foreach ($this->all() as $meal) {
            if ($meal->id === $id) {
                return $meal;
            }
        }

        return null;
    }

    /** @return list<MealFacts> a restaurant's approved meals, newest approval first */
    public function ofBrand(int $brandId): array
    {
        return array_values(array_filter($this->all(), fn (MealFacts $m) => $m->brandId === $brandId));
    }

    /** @return list<MealFacts> every public meal, built once per catalog version */
    private function all(): array
    {
        return $this->cache->remember('meals', function () {
            $products = $this->approved();
            $values = $this->values($products->modelKeys());
            $estimated = $this->estimated();

            return $products
                ->map(fn (Product $product) => $this->facts($product, $values[$product->id] ?? [], isset($estimated[$product->id])))
                ->values()
                ->all();
        });
    }

    /**
     * The official values of the listed products, read as plain rows: 28 a meal, they are by
     * far the most numerous thing here, and models of them took most of the rebuild's time.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<string, array{amount: float, laboratory: bool}>> by product id, then nutrient code
     */
    private function values(array $productIds): array
    {
        $values = [];
        foreach (array_chunk($productIds, 500) as $ids) {
            $rows = DB::table('food_nutrient_values as v')
                ->join('nutrients as n', 'n.id', '=', 'v.nutrient_id')
                ->whereIn('v.product_id', $ids)
                ->whereIn('n.code', self::NUTRIENTS)
                ->orderBy('v.id')
                ->get(['v.product_id', 'n.code', 'v.amount_per_100g', 'v.method']);
            foreach ($rows as $row) {
                $values[(int) $row->product_id][$row->code] = [
                    'amount' => (float) $row->amount_per_100g,
                    'laboratory' => $row->method === NutrientValueMethod::Laboratory->value,
                ];
            }
        }

        return $values;
    }

    /** @return Collection<int, Product> */
    private function approved(): Collection
    {
        return NutritionApprovalStatus::withApprovalData($this->publicProducts())
            ->with([
                'brand:id,name,slug,kind,is_platform',
                'recipeIngredients.ingredientRecord.food:id,name_ar',
                'recipeIngredients.preparation:id,name',
                'recipeIngredients.ingredientProduct:id,name',
            ])
            ->get()
            // "Changed after approval" values no longer describe the recipe: keep them off the site.
            ->filter(fn (Product $product) => NutritionApprovalStatus::of($product) === NutritionApprovalStatus::Approved)
            ->sortByDesc(fn (Product $product) => $product->recipe?->nutrition_approved_at);
    }

    /**
     * The products one of whose foods stands in for a food we lack, in the recipe itself or inside
     * what else it is made of, however deep (MadeGraph).
     *
     * @return array<int, true> by product id
     */
    private function estimated(): array
    {
        $proxies = FoodSourceRecord::query()->where('notes', 'like', self::PROXY_NOTE_PREFIX.'%')->select('id');
        $products = ProductRecipe::query()
            ->whereIn('id', ProductRecipeIngredient::query()->whereIn('food_source_record_id', $proxies)->select('product_recipe_id'))
            ->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $preparations = PreparationIngredient::query()->whereIn('food_source_record_id', $proxies)
            ->distinct()->pluck('preparation_id')->map(fn ($id) => (int) $id)->all();

        return array_fill_keys([...$products, ...$this->graph->uses($preparations, $products)['products']], true);
    }

    /** @return Builder<Product> */
    private function publicProducts(): Builder
    {
        return Product::query()
            ->where('products.is_active', true)
            ->whereHas('brand', fn (Builder $q) => $q->where('is_active', true));
    }

    /** @param  array<string, array{amount: float, laboratory: bool}>  $values */
    private function facts(Product $product, array $values, bool $estimated): MealFacts
    {
        $verification = $this->verification($values, $estimated);
        $serving = $this->servingGrams($product);
        $factor = ($serving ?? 100) / 100;
        // The site names what the restaurant made itself ("كريمة تمر"), not its foods (the owner's decision 1a).
        $names = [];
        foreach ($product->recipeIngredients as $line) {
            if (! $line instanceof ProductRecipeIngredient) {
                continue;
            }
            $names[] = $line->preparation->name ?? $line->ingredientProduct->name ?? $line->ingredientRecord?->food?->name_ar;
        }
        $names = array_values(array_unique(array_filter($names)));

        return new MealFacts(
            id: $product->id,
            name: $product->name,
            brand: $product->brand->name,
            description: $product->description,
            servingGrams: $serving,
            nutrients: array_map(fn (array $value) => $value['amount'] * $factor, $values),
            verification: $verification,
            image: $product->img ? Storage::disk('public')->url($product->img) : null,
            allergens: $product->allergens ?? [],
            allergensChecked: $product->allergens !== null,
            ingredients: $names,
            brandId: $product->brand_id,
            categoryId: $product->category_id,
            platform: (bool) $product->brand->is_platform,
            withBread: (bool) $product->eaten_with_bread,
            contributions: $this->contributions($product, $serving, $verification),
            lines: $this->lines($product, $serving, $verification),
            brandKind: $this->kindOf($product),
            servingUnit: $product->recipe instanceof ProductRecipe ? $product->recipe->serving_unit : ServingUnit::Plate,
            brandSlug: $product->brand instanceof Brand ? $product->brand->slug : null,
            // The kitchen's dishes are to learn from, not sold.
            price: $product->isPlatform() ? null : $product->price,
            approvedBy: $product->isPlatform() ? null : $product->recipe?->nutrition_approved_by,
        );
    }

    /** «مطعم» or «براند» next to the place's name; none for the platform's kitchen. */
    private function kindOf(Product $product): ?string
    {
        $brand = $product->brand;

        return $brand instanceof Brand && ! $brand->is_platform ? $brand->kind->getLabel() : null;
    }

    /**
     * What each ingredient brings to the portion shown (step 4): the whole recipe's amounts,
     * kept at approval, times portion / cooked weight. None for laboratory values, which the
     * recipe does not explain, and ranks only for a restaurant.
     */
    private function contributions(Product $product, ?float $serving, string $verification): array
    {
        $recipe = $product->recipe;
        if (! $recipe instanceof ProductRecipe || ! $recipe->contributions || $verification === 'verified') {
            return [];
        }
        $weight = (float) $recipe->weight_after_cooking_g;

        return $weight > 0 ? Contributions::rows(
            array_intersect_key($recipe->contributions, array_flip(self::NUTRIENTS)),
            ($serving ?? 100) / $weight,
            ranksOnly: ! $product->isPlatform(),
        ) : [];
    }

    /** What each ingredient brings to the portion, to try a suggestion (step 6); a restaurant's on-top lines only. */
    private function lines(Product $product, ?float $serving, string $verification): array
    {
        $recipe = $product->recipe;
        if (! $recipe instanceof ProductRecipe || ! $recipe->contributions || $verification === 'verified') {
            return [];
        }
        $weight = (float) $recipe->weight_after_cooking_g;

        return $weight > 0 ? Contributions::lines($recipe->contributions, ($serving ?? 100) / $weight, afterOnly: ! $product->isPlatform()) : [];
    }

    /** One serving after cooking; null when the recipe lacks a cooked weight or servings. */
    private function servingGrams(Product $product): ?float
    {
        $recipe = $product->recipe;
        $weight = (float) ($recipe?->weight_after_cooking_g ?? 0);
        $servings = (float) ($recipe?->servings ?? 0);

        return $weight > 0 && $servings > 0 ? $weight / $servings : null;
    }

    /**
     * verified = the dish itself has laboratory values; estimated = an ingredient
     * stands in for a food we lack (a proxy); otherwise calculated.
     */
    private function verification(array $values, bool $estimated): string
    {
        if (in_array(true, array_column($values, 'laboratory'), true)) {
            return 'verified';
        }

        return $estimated ? 'estimated' : 'calculated';
    }
}
