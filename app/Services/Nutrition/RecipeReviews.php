<?php

namespace App\Services\Nutrition;

use App\Auth\Access;
use App\Data\Nutrition\RecipeReview;
use App\Enums\NutritionApprovalStatus;
use App\Enums\ServingUnit;
use App\Exceptions\RecipeNotApprovable;
use App\Models\FoodNutrientValue;
use App\Models\Product;
use App\Models\ProductReviewNote;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Site\PublicCatalogCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * «اعتماد الوصفات» (the owner's decisions 5a–12a): the meals a client's nutritionist, or the
 * reviewers, approve. What the table shows for each, how many wait for a person, approving in one
 * press, and the owner's rule for whoever approves: a recipe they edit is worked out again and
 * stays approved.
 */
final class RecipeReviews
{
    public function __construct(
        private readonly RecipeAnalysisService $analysis,
        private readonly RecipeSnapshots $snapshots,
        private readonly PublicCatalogCache $cache,
        private readonly PreparationReviews $preparations,
    ) {}

    /**
     * A page of meals, in a fixed number of queries however many they are.
     *
     * @param  Collection<int, Product>  $products  loaded through NutritionApprovalStatus::withApprovalData
     * @return array<int, RecipeReview> by product id
     */
    public function of(Collection $products): array
    {
        $results = $this->analysis->analyzeMany($products);
        $snapshots = $this->snapshots->of($products);
        $approvedKcal = $this->approvedKcal($products);
        $notes = ProductReviewNote::query()->open()->whereIn('product_id', $products->modelKeys())->oldest('id')->pluck('body', 'product_id');

        $out = [];
        foreach ($products as $product) {
            $id = (int) $product->getKey();
            $result = $results[$id] ?? null;
            $lacks = RecipeAnalysisService::missingFrom($result);
            $status = NutritionApprovalStatus::of($product);
            $unit = $product->recipe?->serving_unit instanceof ServingUnit ? $product->recipe->serving_unit : ServingUnit::Plate;
            $kept = $product->recipe?->approved_recipe;

            $values = $partial = [];
            foreach ($lacks === [] && $result !== null ? $result->perServing() : [] as $row) {
                $values[$row['nutrient']['code']] = $row['amount'];
                if ($row['amount'] !== null && $row['missing_from'] !== []) {
                    $partial[$row['nutrient']['code']] = array_values(array_unique($row['missing_from']));
                }
            }

            $out[$id] = new RecipeReview(
                status: $status,
                unit: $unit,
                grams: $result?->hasWeightAfterCooking() ? $result->weightAfterCookingG / $result->servings : null,
                values: $values,
                partial: $partial,
                missing: [...$lacks, ...($product->allergens === null ? [RecipeAnalysisService::ALLERGENS] : [])],
                impossible: $result?->impossible($unit),
                changes: $status === NutritionApprovalStatus::Changed ? RecipeDiff::between($kept, $snapshots[$id] ?? null) : [],
                wasKcal: ! empty($kept['weight']) && isset($approvedKcal[$id])
                    ? $approvedKcal[$id] * $kept['weight'] / 100 / max((float) $kept['servings'], 0.01)
                    : null,
                version: RecipeSnapshots::version($snapshots[$id] ?? null),
                note: $notes[$id] ?? null,
            );
        }

        return $out;
    }

    /**
     * The meals this person approves, restaurants' only, once they have a recipe to read.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public static function approvedBy(User $user, Builder $query): Builder
    {
        $query->has('recipeIngredients')->whereHas('brand', fn (Builder $brand) => $brand->where('is_platform', false));

        return match (true) {
            $user->isSuperAdmin() => $query->whereRaw('1 = 0'),
            $user->allows(Access::NUTRITION_APPROVE) => $query,
            default => $query->whereIn($query->qualifyColumn('brand_id'), $user->reviewedBrandIds()),
        };
    }

    /** One meal, for its own page. */
    public function one(Product $product): RecipeReview
    {
        $fresh = NutritionApprovalStatus::withApprovalData(Product::query())->whereKey($product->getKey())->get();
        abort_if($fresh->isEmpty(), 404);

        return $this->of($fresh)[(int) $product->getKey()];
    }

    /**
     * How many complete meals wait for this person to approve: a nutritionist's clients', or for a
     * reviewer those of every client without a nutritionist of its own.
     */
    public function waitingFor(User $user): int
    {
        if ($user->isSuperAdmin() || ! $user->approvesRecipes()) {
            return 0;
        }
        $due = $this->waitingByBrand();
        $mine = $user->allows(Access::NUTRITION_APPROVE)
            ? array_diff(array_keys($due), array_diff(BrandNutritionist::linkedBrandIds(), $user->reviewedBrandIds()))
            : $user->reviewedBrandIds();

        return array_sum(array_intersect_key($due, array_flip($mine)));
    }

    /**
     * Approves a meal as the person saw it ($seen: RecipeReview::$version). Changed meanwhile by
     * its restaurant, it is not: they would sign numbers they never read.
     *
     * @throws RecipeNotApprovable why not, in words for the person
     */
    public function approve(Product $product, User $by, string $seen): void
    {
        $product = Product::query()->findOrFail($product->getKey());
        if (RecipeSnapshots::version($this->snapshots->one($product)) !== $seen) {
            throw new RecipeNotApprovable("تغيّرت وصفة «{$product->name}» هلّق. راجع الأرقام الجديدة وبعدين اعتمدها.");
        }

        $this->makeOfficial($product, $by);
    }

    /**
     * After whoever approves saved a recipe they edited (the owner's rule): approved before, it is
     * worked out again and approved in their name in the same save, so call this inside the save's
     * transaction. Waiting, it goes on waiting unless they asked to approve it too. Its restaurant
     * hears what changed either way. The approved meals with a preparation this product is in are
     * worked out again with it, as when that preparation itself is corrected.
     *
     * @param  array<string, mixed>|null  $before  the recipe before this save (RecipeSnapshots)
     * @param  list<int>  $approvedWith  those meals (PreparationReviews::mealsWith), the ones approved before it
     * @return string|null why a waiting recipe was saved but not approved as asked
     *
     * @throws RecipeNotApprovable the meal, or one of those, is on the site and could not stay there like this: undo the save
     */
    public function saved(Product $product, User $by, ?array $before, bool $wasApproved, bool $approve, array $approvedWith = []): ?string
    {
        $product = NutritionApprovalStatus::withApprovalData(Product::query())->findOrFail($product->getKey());
        $changes = RecipeDiff::between($before, $this->snapshots->one($product));
        // Read from the dates too: a row saved again counts even where the words are the same.
        $touched = $changes !== [] || NutritionApprovalStatus::of($product) !== NutritionApprovalStatus::Approved;

        if ($approvedWith !== []) {
            $with = $this->preparations->mealsWith($product)->whereIn('id', $approvedWith);
            // Renamed, or counted in more plates: a gram of it is what it was.
            if (PreparationReviews::approved($with)->count() < $with->count()) {
                $this->preparations->keepApproved($with, $by);
            }
        }

        $refusal = null;
        if ($approve || ($wasApproved && $touched)) {
            try {
                $this->makeOfficial($product, $by, $changes, $wasApproved);

                return null;
            } catch (RecipeNotApprovable $e) {
                if ($wasApproved) {
                    throw $e;
                }
                $refusal = $e->getMessage();
            }
        }
        app(ProductNotices::class)->edited($product, $by, $changes, $wasApproved);

        return $refusal;
    }

    /**
     * @param  list<string>  $changes
     *
     * @throws RecipeNotApprovable
     */
    private function makeOfficial(Product $product, User $by, array $changes = [], bool $kept = false): void
    {
        $result = $this->analysis->analyzeMany(new Collection([$product]))[(int) $product->getKey()] ?? null;
        $missing = [...RecipeAnalysisService::missingFrom($result), ...(! $kept && $product->allergens === null ? [RecipeAnalysisService::ALLERGENS] : [])];
        if ($result === null || $missing !== []) {
            throw new RecipeNotApprovable('ناقصة: '.implode('، ', $missing).'.');
        }

        $this->analysis->approve($product, $result, $by, $changes, $kept);
    }

    /**
     * Complete meals waiting for approval, by brand. Worked out once after a change to any recipe,
     * then read from the cache: the count sits in the side menu of every page.
     *
     * @return array<int, int> brand id => how many
     */
    private function waitingByBrand(): array
    {
        return $this->cache->remember('recipe-reviews.waiting', function (): array {
            $products = NutritionApprovalStatus::whereWaiting(Product::query())
                ->whereHas('brand', fn (Builder $brand) => $brand->where('is_platform', false))
                ->get(['id', 'brand_id', 'allergens']);
            $missing = $this->analysis->missingMany($products);

            return $products->filter(fn (Product $product) => $missing[(int) $product->id] === [])
                ->countBy(fn (Product $product) => (int) $product->brand_id)->all();
        });
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array<int, float> the official calories per 100 g, by product id
     */
    private function approvedKcal(Collection $products): array
    {
        return FoodNutrientValue::query()->whereIn('product_id', $products->modelKeys())
            ->whereHas('nutrient', fn (Builder $nutrient) => $nutrient->where('code', 'energy_kcal'))
            ->pluck('amount_per_100g', 'product_id')->map(fn ($kcal) => (float) $kcal)->all();
    }
}
