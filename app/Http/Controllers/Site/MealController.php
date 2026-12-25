<?php

namespace App\Http\Controllers\Site;

use App\Data\Nutrition\MealFacts;
use App\Enums\BrandKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Meals\MealSearchRequest;
use App\Services\Nutrition\Fit\MealFitService;
use App\Services\Site\MealApprovers;
use App\Services\Site\MealCatalog;
use App\Support\Site\Pages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The approved meals, and one meal with its verdict for the signed-in person. */
class MealController extends Controller
{
    /** "Suits me": very well (4) or in moderation (3). */
    private const SUITING_LEVEL = 3;

    public function index(MealSearchRequest $request, MealCatalog $catalog, MealFitService $fits): View
    {
        $found = $catalog->meals(search: $request->search());
        // How many each source has for this search, on its button, so nothing found elsewhere is missed.
        $counts = array_map(fn (string $source) => count(array_filter($found, fn (MealFacts $m) => self::from($m) === $source)),
            array_combine(MealSearchRequest::SOURCES, MealSearchRequest::SOURCES));
        $meals = array_filter($found, fn (MealFacts $m) => self::from($m) === $request->source());

        // "Suits me" needs every verdict to filter; otherwise only the meals on this page are judged.
        if ($request->onlySuiting() && $fits->sheetFor($request->user()) !== null) {
            $verdicts = $fits->judgeAll($request->user(), $meals);
            $meals = array_filter($meals, fn (MealFacts $m) => $verdicts[$m->id]->level >= self::SUITING_LEVEL);
        }

        $page = Pages::of($meals, $request);
        $verdicts ??= $fits->judgeAll($request->user(), $page->items());

        return view('site.pages.meals.index', [
            'dishes' => array_map(fn (MealFacts $m) => $m->card($verdicts[$m->id] ?? null), $page->items()),
            'page' => $page,
            'search' => $request->search(),
            'onlySuiting' => $request->onlySuiting(),
            'source' => $request->source(),
            'counts' => $counts,
            'personal' => $fits->sheetFor($request->user()) !== null,
        ]);
    }

    /** Where a meal comes from, as the page's filter names it (MealFacts keeps the kind as its label). */
    private static function from(MealFacts $meal): string
    {
        return $meal->platform ? 'kitchen' : ($meal->brandKind === BrandKind::Brand->getLabel() ? 'brand' : 'restaurant');
    }

    public function show(Request $request, int $meal, MealCatalog $catalog, MealFitService $fits, MealApprovers $approvers): View
    {
        $facts = $catalog->find($meal) ?? abort(404);

        $fit = $fits->judge($request->user(), $facts);

        return view('site.pages.meals.show', [
            'meal' => $facts,
            'approver' => $approvers->of($facts),
            'fit' => $fit,
            'suggestions' => $fits->suggest($request->user(), $facts, $fit),
            'personal' => $fits->sheetFor($request->user()) !== null,
        ]);
    }
}
