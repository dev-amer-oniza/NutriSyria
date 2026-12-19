<?php

namespace App\Http\Controllers\Site;

use App\Data\Nutrition\MealFacts;
use App\Data\Nutrition\MealSuggestion;
use App\Data\Nutrition\RecipeLine;
use App\Exceptions\CalculatorTrialsUsedUp;
use App\Exceptions\MealScanUnavailable;
use App\Exceptions\RecipeRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calculator\CalculatorRequest;
use App\Http\Requests\Calculator\IngredientRequestForm;
use App\Http\Requests\Calculator\MealScanRequest;
use App\Models\Product;
use App\Services\Calculator\CalculatorSubscriptions;
use App\Services\Calculator\CalculatorTrials;
use App\Services\Calculator\IngredientRequests;
use App\Services\Calculator\MealScan\MealScanner;
use App\Services\Calculator\SavedMeals;
use App\Services\Nutrition\Fit\MealSuggestions;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Site\Kitchen\CustomRecipeAnalyzer;
use App\Services\Site\Kitchen\KitchenIngredientCatalog;
use App\Services\Site\MealCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "حاسبة الوجبات": a meal of one's own, blank or started from a Syrian kitchen dish ("ابدأ من…"),
 * analysed and never stored. Anyone sees the page; analysing takes an account (the owner's
 * decision 1a). Routing only: the work is in CustomRecipeAnalyzer and KitchenIngredientCatalog.
 */
class CalculatorController extends Controller
{
    public function show(Request $request, MealCatalog $catalog, RecipeAnalysisService $analysis, KitchenIngredientCatalog $ingredients, CalculatorTrials $trials, CalculatorSubscriptions $subscriptions, SavedMeals $savedMeals, MealScanner $scanner): View
    {
        $user = $request->user();
        // "وجباتي": one of the person's own meals opened again, its recipe and its last values (2a).
        $saved = $user && $request->integer('meal') ? $savedMeals->find($user, $request->integer('meal')) : null;
        $dish = $saved ? ($saved->recipe['from'] ?? null) : ($request->integer('from') ?: null);
        $meal = $dish ? $catalog->find($dish) : null;
        $ours = $meal?->platform ? $this->recipeOf($meal, $analysis, $ingredients) : null;
        [$start, $applied] = $ours && ! $saved ? $this->applied($request, $ours, $ingredients) : [null, null];
        if ($saved) {
            $start = ['name' => $saved->name, ...$saved->recipe];
        }
        $status = $user ? $trials->status($user) : null;

        return view('site.pages.calculator', [
            'dishes' => array_map(fn (MealFacts $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'image' => $m->image,
                'url' => route('site.calculator', ['from' => $m->id]),
            ], $catalog->kitchen()),
            'from' => $ours ? $meal : null,
            'recipe' => $start,
            'original' => $ours,
            'applied' => $applied,
            'trials' => $status,
            'saved' => $saved,
            'scanReady' => $scanner->available(),
            // The paywall says "عم نراجعه" instead of asking again while a receipt waits.
            'receiptWaiting' => $status !== null && ! $status->unlimited && $subscriptions->state($request->user())->pending(),
        ]);
    }

    /** The old "اطبخها على طريقتك" address of a dish: now the calculator, started from it. */
    public function legacy(Request $request, int $dish): RedirectResponse
    {
        return redirect()->route('site.calculator', ['from' => $dish] + $request->query(), 301);
    }

    /** One kitchen dish's recipe, to open it on the calculator without leaving the page ("من المطبخ السوري"). */
    public function dish(int $dish, MealCatalog $catalog, RecipeAnalysisService $analysis, KitchenIngredientCatalog $ingredients): JsonResponse
    {
        $meal = $catalog->find($dish);
        abort_unless($meal?->platform, 404);

        return response()->json([
            'id' => $meal->id,
            'name' => $meal->name,
            'image' => $meal->image,
            'recipe' => $this->recipeOf($meal, $analysis, $ingredients),
        ]);
    }

    /** The approved ingredients and their units, for the form's search (cached, no query). */
    public function ingredients(KitchenIngredientCatalog $ingredients): JsonResponse
    {
        return response()->json($ingredients->all())->header('Cache-Control', 'private, max-age=300');
    }

    /**
     * Analysed first, counted after: a meal that cannot be analysed (nothing to weigh, a dish
     * that is not ours) never costs a trial.
     */
    public function analyze(CalculatorRequest $request, CustomRecipeAnalyzer $analyzer, CalculatorTrials $trials): JsonResponse
    {
        try {
            $result = $analyzer->analyze($request->draft(), $request->user(), $request->startDish(), $request->mealName());
            $status = $trials->spend($request->user(), $request->trial());
        } catch (RecipeRejected $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (CalculatorTrialsUsedUp $e) {
            return response()->json(['message' => $e->getMessage(), 'used_up' => true, 'trials' => $trials->status($request->user())->toArray()], 402);
        }

        return response()->json([
            'html' => view('site.components.custom-recipe-result', ['result' => $result])->render(),
            'trials' => $status->toArray(),
        ]);
    }

    /** "ما لقيت المكوّن؟": sent to the admins; the person hears in the bell once it is added. */
    public function requestIngredient(IngredientRequestForm $request, IngredientRequests $requests): JsonResponse
    {
        $sent = $requests->request($request->user(), $request->validated('ingredient'), $request->validated('details'));

        return response()->json([
            'message' => "وصلنا طلبك لـ«{$sent->name}». منضيفه بأسرع وقت، ومنبعتلك إشعار لما يصير متوفر.",
        ]);
    }

    /**
     * "صوّر واكتب شو أكلت": the plate's lines proposed from the photo and the words, checked
     * against our ingredients (MealScanner). Costs no trial: the analysis after it does.
     */
    public function scan(MealScanRequest $request, MealScanner $scanner): JsonResponse
    {
        try {
            $plate = $scanner->scan($request->user(), $request->validated('description'), $request->validated('photo'));
        } catch (MealScanUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if ($plate['lines'] === [] && $plate['missing'] === []) {
            return response()->json(['message' => 'ما قدرنا نعرف شو بالصحن. اكتب أوضح شو فيه، أو عبّي المكوّنات بإيدك.'], 422);
        }

        return response()->json($plate);
    }

    /** Our recipe of a kitchen dish, as the form starts (only lines a person may use). */
    private function recipeOf(MealFacts $meal, RecipeAnalysisService $analysis, KitchenIngredientCatalog $ingredients): array
    {
        $recipe = $analysis->draftOf(Product::with('recipe')->findOrFail($meal->id));
        $allowed = $ingredients->ids();

        return [
            'name' => $meal->name,
            'lines' => array_values(array_map(fn (RecipeLine $l) => [
                'record_id' => $l->recordId, 'unit_id' => $l->unitId, 'amount' => $l->amount,
                'portion_id' => $l->portionId, 'after' => $l->addedAfterCooking,
            ], array_filter($recipe->lines, fn (RecipeLine $l) => isset($allowed[$l->recordId])))),
            'servings' => $recipe->servings,
            'weight_after' => $recipe->weightAfterCookingG,
        ];
    }

    /**
     * "اطبخها هكذا" (step 6): the suggestion from the meal page applied to our recipe, said in a
     * strip above it. Only a cut of an ingredient the recipe has; anything else opens it as it is.
     *
     * @return array{0: array, 1: ?string} the recipe to start from, and what was applied
     */
    private function applied(Request $request, array $recipe, KitchenIngredientCatalog $ingredients): array
    {
        $changes = [];
        foreach (array_slice((array) $request->query('c', []), 0, 2) as $c) {
            $name = is_array($c) ? mb_substr((string) ($c['i'] ?? ''), 0, 120) : '';
            $keep = is_array($c) ? (float) ($c['k'] ?? -1) : -1.0;
            $valid = array_filter([0.0, ...MealSuggestions::KEEP], fn (float $k) => abs($k - $keep) < 0.001);
            if ($name === '' || $valid === []) {
                return [$recipe, null];
            }
            $changes[] = ['ingredient' => $name, 'after' => (bool) ($c['a'] ?? false), 'keep' => array_values($valid)[0]];
        }
        if ($changes === []) {
            return [$recipe, null];
        }

        $names = array_column($ingredients->all(), 'name', 'id');
        foreach ($changes as $change) {
            $lines = [];
            $found = false;
            foreach ($recipe['lines'] as $line) {
                if (($names[$line['record_id']] ?? null) === $change['ingredient'] && $line['after'] === $change['after']) {
                    $found = true;
                    if ($change['keep'] <= 0) {
                        continue;
                    }
                    $line['amount'] = self::scaled((float) $line['amount'], $change['keep']);
                }
                $lines[] = $line;
            }
            if (! $found) {
                return [$recipe, null];
            }
            $recipe['lines'] = $lines;
        }

        // Less of an ingredient weighs less: the cooked weight is estimated again from ours.
        return [[...$recipe, 'weight_after' => null], (new MealSuggestion($changes, 0))->text(false)];
    }

    /** An amount cut to an easy number: whole above 10, halves below (the same in site.js). */
    public static function scaled(float $amount, float $keep): float
    {
        $cut = $amount * $keep;

        return $cut >= 10 ? round($cut) : max(0.5, round($cut * 2) / 2);
    }
}
