<?php

namespace App\Services\Nutrition;

use App\Data\Nutrition\Made;
use App\Data\Nutrition\PreparationMeal;
use App\Data\Nutrition\RecipeLine;
use App\Enums\NutritionApprovalStatus;
use App\Enums\ServingUnit;
use App\Exceptions\RecipeNotApprovable;
use App\Models\Preparation;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * A preparation moves every meal it is in (كريمة تمر in a parfait and a cake):
 *  - changed by its restaurant, those on the menu leave it until they are approved again, so their
 *    names are told before the save (the owner's decision 10a), and whoever approves them reads
 *    them together (9a);
 *  - changed by whoever approves the recipes, every approved meal using it is worked out again and
 *    stays approved in the same save, or nothing is saved (the owner's rule, as RecipeReviews).
 * It reaches a meal through another preparation too: one made of a product that uses it
 * (MadeGraph). And so does a product that is itself in a preparation (mealsWith).
 *
 * @phpstan-import-type Prep from RecipeSnapshots
 */
final class PreparationReviews
{
    public function __construct(
        private readonly RecipeAnalysisService $analysis,
        private readonly RecipeSnapshots $snapshots,
        private readonly MadeGraph $graph,
    ) {}

    /**
     * The meals whose recipe uses it, by name, with what their status is read from.
     *
     * @return Collection<int, Product>
     */
    public function meals(Preparation $preparation): Collection
    {
        return $this->read($this->mealIds($preparation));
    }

    /** @return list<int> the same, by id */
    public function mealIds(Preparation $preparation): array
    {
        return $this->graph->uses([(int) $preparation->getKey()])['products'];
    }

    /**
     * The meals with a preparation this product is in (صوص الكرانولا has the granola): a change to
     * its recipe moves them as it moves the product.
     *
     * @return Collection<int, Product>
     */
    public function mealsWith(Product $product): Collection
    {
        return $this->read($this->graph->uses([], [(int) $product->getKey()])['products']);
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Product>
     */
    private function read(array $ids): Collection
    {
        return $ids === [] ? new Collection : NutritionApprovalStatus::withApprovalData(Product::query())->with('brand')
            ->whereKey($ids)->orderBy('name')->orderBy('id')->get();
    }

    /**
     * Of these, the ones people see on the site now with official numbers.
     *
     * @param  Collection<int, Product>  $meals
     * @return Collection<int, Product>
     */
    public static function onMenu(Collection $meals): Collection
    {
        return self::approved($meals)->filter(fn (Product $meal) => $meal->is_active && $meal->brand?->is_active);
    }

    /**
     * @param  Collection<int, Product>  $meals
     * @return Collection<int, Product>
     */
    public static function approved(Collection $meals): Collection
    {
        return $meals->filter(fn (Product $meal) => NutritionApprovalStatus::of($meal) === NutritionApprovalStatus::Approved);
    }

    /**
     * What changed in it since these meals were approved, when the same can be said of them all;
     * else nothing: each meal's own row tells its own difference.
     *
     * @param  Collection<int, Product>  $meals  through meals()
     * @return list<string>
     */
    public function changes(Preparation $preparation, Collection $meals): array
    {
        $now = $this->snapshots->preparation($preparation);
        $told = [];
        foreach ($meals as $meal) {
            if (NutritionApprovalStatus::of($meal) !== NutritionApprovalStatus::Changed) {
                continue;
            }
            $kept = $meal->recipe?->approved_recipe;
            $changes = RecipeDiff::preparation($kept['preparations'][$preparation->getKey()]
                ?? $kept['inside'][Made::key(Made::PREPARATION, (int) $preparation->getKey())] ?? null, $now);
            if ($changes !== []) {
                $told[implode('|', $changes)] = $changes;
            }
        }

        return count($told) === 1 ? array_values($told)[0] : [];
    }

    /**
     * After whoever approves saved it: the meals approved before are worked out again and approved
     * in their name. Call this inside the save's transaction. Its restaurant hears once, of the
     * preparation, not once a meal.
     *
     * @param  Prep  $before  the preparation before this save
     * @param  list<int>  $approved  the meals that were approved before it
     *
     * @throws RecipeNotApprovable some of them could not stay on the site like this: undo the save
     */
    public function saved(Preparation $preparation, User $by, array $before, array $approved): void
    {
        $changes = RecipeDiff::preparation($before, $this->snapshots->preparation($preparation));
        $meals = $this->meals($preparation);
        $kept = $meals->whereIn('id', $approved);
        // Read from the dates too: a row saved again counts even where the words are the same.
        if ($changes === [] && self::approved($kept)->count() === $kept->count()) {
            return;
        }

        $this->keepApproved($kept, $by);

        app(ProductNotices::class)->preparationEdited($preparation, $by, $changes, $kept);
    }

    /**
     * These approved meals, worked out again with what changed inside them and approved in the name
     * of whoever changed it: all of them, or none.
     *
     * @param  Collection<int, Product>  $kept
     *
     * @throws RecipeNotApprovable
     */
    public function keepApproved(Collection $kept, User $by): void
    {
        $results = $this->analysis->analyzeMany($kept);
        $refused = [];
        foreach ($kept as $meal) {
            $why = self::blocker($meal, $results[(int) $meal->id] ?? null);
            if ($why !== null) {
                $refused[] = "«{$meal->name}» {$why}.";
            }
        }
        if ($refused !== []) {
            throw new RecipeNotApprovable(implode(' ', array_slice($refused, 0, 3)).(count($refused) > 3 ? ' وغيرها.' : ''));
        }
        foreach ($kept as $meal) {
            $this->analysis->approve($meal, $results[(int) $meal->id], $by, kept: true);
        }
    }

    /**
     * Every meal using it, by the preparation as saved and as it is being written.
     *
     * @param  Collection<int, Product>  $meals  through meals()
     * @param  array{weight: ?float, lines: list<RecipeLine>}  $typed  RecipePreview::preparation
     * @return list<PreparationMeal>
     */
    public function impact(Preparation $preparation, Collection $meals, array $typed): array
    {
        $saved = $this->analysis->analyzeMany($meals);
        $now = $this->analysis->analyzeMany($meals, [(int) $preparation->getKey() => $typed]);

        return array_values($meals->map(function (Product $meal) use ($saved, $now): PreparationMeal {
            $result = $now[(int) $meal->id] ?? null;

            return new PreparationMeal(
                name: (string) $meal->name,
                status: NutritionApprovalStatus::of($meal),
                was: self::kcal($saved[(int) $meal->id] ?? null),
                now: self::kcal($result),
                blocker: self::blocker($meal, $result),
            );
        })->all());
    }

    private static function blocker(Product $meal, ?RecipeAnalysisResult $result): ?string
    {
        $missing = RecipeAnalysisService::missingFrom($result);

        return $missing !== [] ? 'ناقصة: '.implode('، ', $missing) : $result?->impossible($meal->recipe->serving_unit ?? ServingUnit::Plate);
    }

    /** Of one sold unit; null while the recipe is not complete. */
    private static function kcal(?RecipeAnalysisResult $result): ?float
    {
        if ($result === null || RecipeAnalysisService::missingFrom($result) !== []) {
            return null;
        }
        foreach ($result->perServing() as $row) {
            if ($row['nutrient']['code'] === 'energy_kcal') {
                return $row['amount'];
            }
        }

        return null;
    }
}
