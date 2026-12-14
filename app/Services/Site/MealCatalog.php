<?php

namespace App\Services\Site;

use App\Data\Nutrition\MealFacts;
use App\Enums\NutrientValueMethod;
use App\Enums\NutritionApprovalStatus;
use App\Enums\ServingUnit;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use App\Services\Import\ArabicNormalizer;
use App\Services\Nutrition\Contributions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Meals shown on the public site. Only products whose official values are
 * approved by a nutritionist and still match the recipe (status Approved),
 * from active products of active brands.
 */
class MealCatalog
{
    public function __construct(private readonly PublicCatalogCache $cache) {}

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

    /** @return list<MealFacts> the Syrian kitchen's approved dishes, by name: the calculator's starts */
    public function kitchen(): array
    {
        $dishes = array_values(array_filter($this->all(), fn (MealFacts $m) => $m->platform));
        usort($dishes, fn (MealFacts $a, MealFacts $b) => strcmp($a->name, $b->name));

        return $dishes;
    }

    /** @return list<MealFacts> a restaurant's approved meals, newest approval first */
    public function ofBrand(int $brandId): array
    {
        return array_values(array_filter($this->all(), fn (MealFacts $m) => $m->brandId === $brandId));
    }

    /** @return list<MealFacts> every public meal, built once per catalog version */
    private function all(): array
    {
        return $this->cache->remember('meals', fn () => $this->approved()
            ->map(fn (Product $product) => $this->facts($product))
            ->values()
            ->all());
    }

    /** @return Collection<int, Product> */
    private function approved(): Collection
    {
        return NutritionApprovalStatus::withApprovalData($this->publicProducts())
            ->with([
                'brand:id,name,kind,is_platform',
                'nutrientValues' => fn ($q) => $q->with('nutrient:id,code')
                    ->whereHas('nutrient', fn ($n) => $n->whereIn('code', self::NUTRIENTS)),
                'recipeIngredients.ingredientRecord.food:id,name_ar,allergens,allergens_checked',
                'recipeIngredients.preparation.ingredients.ingredientRecord.food:id,name_ar,allergens,allergens_checked',
            ])
            ->withExists(['recipeIngredients as uses_proxy' => fn (Builder $q) => $q
                ->where(fn (Builder $line) => $line
                    ->whereHas('ingredientRecord', fn (Builder $r) => $r->where('notes', 'like', self::PROXY_NOTE_PREFIX.'%'))
                    ->orWhereHas('preparation.ingredients.ingredientRecord', fn (Builder $r) => $r->where('notes', 'like', self::PROXY_NOTE_PREFIX.'%')))])
            ->get()
            // "Changed after approval" values no longer describe the recipe: keep them off the site.
            ->filter(fn (Product $product) => NutritionApprovalStatus::of($product) === NutritionApprovalStatus::Approved)
            ->sortByDesc(fn (Product $product) => $product->recipe?->nutrition_approved_at);
    }

    private function publicProducts(): Builder
    {
        return Product::query()
            ->where('products.is_active', true)
            ->whereHas('brand', fn (Builder $q) => $q->where('is_active', true));
    }

    private function facts(Product $product): MealFacts
    {
        $serving = $this->servingGrams($product);
        $factor = ($serving ?? 100) / 100;
        // A preparation's foods count for its allergens; the site names the preparation itself
        // ("كريمة تمر"), not its foods (the owner's decision 1a).
        $foods = collect();
        $names = [];
        foreach ($product->recipeIngredients as $line) {
            if (! $line instanceof ProductRecipeIngredient) {
                continue;
            }
            $preparation = $line->preparation;
            if ($preparation !== null) {
                $names[] = $preparation->name;
                foreach ($preparation->ingredients as $part) {
                    $foods->push($part->ingredientRecord?->food);
                }
            } else {
                $food = $line->ingredientRecord?->food;
                $names[] = $food?->name_ar;
                $foods->push($food);
            }
        }
        $foods = $foods->filter()->unique('id');
        $names = array_values(array_unique(array_filter($names)));

        return new MealFacts(
            id: $product->id,
            name: $product->name,
            brand: $product->brand->name,
            description: $product->description,
            servingGrams: $serving,
            nutrients: $product->nutrientValues
                ->mapWithKeys(fn ($value) => [$value->nutrient->code => (float) $value->amount_per_100g * $factor])
                ->all(),
            verification: $this->verification($product),
            image: $product->img ? Storage::disk('public')->url($product->img) : null,
            allergens: $foods->flatMap(fn ($food) => $food->allergens ?? [])->unique()->values()->all(),
            allergensChecked: $foods->isNotEmpty() && $foods->every(fn ($food) => $food->allergens_checked),
            ingredients: $names,
            brandId: $product->brand_id,
            categoryId: $product->category_id,
            platform: (bool) $product->brand->is_platform,
            withBread: (bool) $product->eaten_with_bread,
            contributions: $this->contributions($product, $serving),
            lines: $this->lines($product, $serving),
            brandKind: $this->kindOf($product),
            servingUnit: $product->recipe instanceof ProductRecipe ? $product->recipe->serving_unit : ServingUnit::Plate,
            brandSlug: $product->brand instanceof Brand ? $product->brand->slug : null,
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
    private function contributions(Product $product, ?float $serving): array
    {
        $recipe = $product->recipe;
        if (! $recipe instanceof ProductRecipe || ! $recipe->contributions || $this->verification($product) === 'verified') {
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
    private function lines(Product $product, ?float $serving): array
    {
        $recipe = $product->recipe;
        if (! $recipe instanceof ProductRecipe || ! $recipe->contributions || $this->verification($product) === 'verified') {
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
    private function verification(Product $product): string
    {
        if ($product->nutrientValues->contains(fn ($value) => $value->method === NutrientValueMethod::Laboratory)) {
            return 'verified';
        }

        return $product->uses_proxy ? 'estimated' : 'calculated';
    }
}
