<?php

namespace App\Services\Site\Kitchen;

use App\Data\Nutrition\CustomRecipeResult;
use App\Data\Nutrition\MealFacts;
use App\Data\Nutrition\RecipeDraft;
use App\Data\Nutrition\RecipeLine;
use App\Enums\FoodSourceStatus;
use App\Enums\ServingUnit;
use App\Exceptions\RecipeRejected;
use App\Models\FoodSourceRecord;
use App\Models\Product;
use App\Models\User;
use App\Services\Nutrition\Contributions;
use App\Services\Nutrition\Fit\MealFitService;
use App\Services\Nutrition\RecipeAnalysisResult;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Site\MealCatalog;
use App\Services\Site\PublicCatalogCache;
use Illuminate\Support\Collection;

/**
 * "حاسبة الوجبات": a person's own meal, blank or started from a Syrian kitchen dish, through the
 * very same analysis as the panel's, and nothing written anywhere.
 *
 * Kitchen dishes only as a start (restaurant recipes stay secret), approved ingredients only. A
 * fixed number of queries per request: the analysis's own, one for the ingredients' records, and
 * our dish's numbers from the public cache.
 */
class CustomRecipeAnalyzer
{
    /** What a blank meal is called when its person gave it no name. */
    public const UNNAMED = 'وجبتي';

    public function __construct(
        private readonly RecipeAnalysisService $analysis,
        private readonly MealCatalog $catalog,
        private readonly PublicCatalogCache $cache,
        private readonly MealFitService $fit,
    ) {}

    /** @param  ?int  $from  the kitchen dish they started from; null for a blank meal */
    public function analyze(RecipeDraft $draft, ?User $user, ?int $from = null, ?string $name = null): CustomRecipeResult
    {
        $original = $from === null ? null : $this->catalog->find($from);
        if ($from !== null && ($original === null || ! $original->platform)) {
            throw RecipeRejected::notAKitchenDish();
        }

        $records = $this->approvedRecords($draft);
        $result = $this->analysis->analyzeDraft($draft);
        if ($result->gramsTotal <= 0) {
            throw RecipeRejected::nothingToWeigh();
        }

        // Not weighed: from one of ours, their ingredients lose in cooking what ours lose (what
        // is added after cooking counts as it is); from blank, the ingredients' own weight (3a).
        $basis = CustomRecipeResult::WEIGHED;
        if (! $result->hasWeightAfterCooking()) {
            $basis = $original ? CustomRecipeResult::FROM_OURS : CustomRecipeResult::FROM_INGREDIENTS;
            $result = $result->withWeightAfterCooking(round($original
                ? $result->gramsBeforeCooking * $this->cookingYield($original->id) + $result->gramsAddedAfterCooking()
                : $result->gramsTotal, 1));
        }

        $meal = $this->facts($original, $this->nameOf($name, $original), $result, $records);
        $fit = $this->fit->judge($user, $meal);

        return new CustomRecipeResult(
            meal: $meal,
            original: $original,
            weightBasis: $basis,
            weightAfterCookingG: (float) $result->weightAfterCookingG,
            unconverted: $result->unconvertedIngredients,
            fit: $fit,
            suggestions: $this->fit->suggest($user, $meal, $fit),
            originalLevel: $fit && $original ? $this->fit->judge($user, $original)?->level : null,
        );
    }

    private function nameOf(?string $name, ?MealFacts $original): string
    {
        $name = trim((string) $name);

        return $name !== '' ? $name : ($original->name ?? self::UNNAMED);
    }

    /**
     * Every line must name an approved record: the site never analyses a draft or rejected one.
     *
     * @return Collection<int, FoodSourceRecord>
     */
    private function approvedRecords(RecipeDraft $draft)
    {
        $ids = array_values(array_unique(array_map(fn (RecipeLine $l) => $l->recordId, $draft->lines)));
        $records = FoodSourceRecord::with('food:id,name_ar,allergens,allergens_checked')
            ->whereKey($ids)
            ->where('status', FoodSourceStatus::Active)
            // A dish's own values (type "recipe") are never an ingredient (KitchenIngredientCatalog).
            ->whereHas('dataSource', fn ($q) => $q->where('is_active', true)->where('type', '!=', 'recipe'))
            ->get()
            ->keyBy('id');

        $unknown = array_values(array_diff($ids, $records->keys()->all()));
        if ($unknown !== []) {
            throw RecipeRejected::unknownIngredients($unknown);
        }

        return $records;
    }

    /** Our dish's cooked weight per gram cooked (1.0 when nothing is lost), kept with the public catalog. */
    private function cookingYield(int $dishId): float
    {
        return $this->cache->remember("kitchen.yield.{$dishId}", function () use ($dishId): float {
            $ours = $this->analysis->analyze(Product::findOrFail($dishId));

            return $ours->gramsBeforeCooking > 0 && $ours->hasWeightAfterCooking()
                ? max(0.1, ($ours->weightAfterCookingG - $ours->gramsAddedAfterCooking()) / $ours->gramsBeforeCooking)
                : 1.0;
        });
    }

    /** @param  Collection<int, FoodSourceRecord>  $records */
    private function facts(?MealFacts $original, string $name, RecipeAnalysisResult $result, $records): MealFacts
    {
        $foods = $records->map(fn (FoodSourceRecord $r) => $r->food)->filter()->unique('id');

        return new MealFacts(
            // A blank meal is no product: 0, so nothing links to or logs it as one.
            id: $original->id ?? 0,
            name: $name,
            brand: $original->brand ?? 'حاسبة الوجبات',
            description: null,
            servingGrams: $result->weightAfterCookingG / $result->servings,
            nutrients: collect($result->perServing())
                ->filter(fn (array $row) => $row['amount'] !== null)
                ->mapWithKeys(fn (array $row) => [$row['nutrient']['code'] => (float) $row['amount']])
                ->all(),
            verification: 'calculated',
            image: $original?->image,
            allergens: $foods->flatMap(fn ($food) => $food->allergens ?? [])->unique()->values()->all(),
            allergensChecked: $foods->isNotEmpty() && $foods->every(fn ($food) => $food->allergens_checked),
            ingredients: $foods->pluck('name_ar')->values()->all(),
            brandId: $original->brandId ?? 0,
            categoryId: $original?->categoryId,
            platform: $original !== null,
            withBread: $original->withBread ?? false,
            // The person's own meal: grams and shares, never stored (step 4, 3a).
            contributions: Contributions::rows($result->contributions(), 1 / $result->servings, ranksOnly: false),
            lines: Contributions::lines($result->contributions(), 1 / $result->servings, afterOnly: false),
            servingUnit: $original->servingUnit ?? ServingUnit::Plate,
            ownRecipe: true,
        );
    }
}
