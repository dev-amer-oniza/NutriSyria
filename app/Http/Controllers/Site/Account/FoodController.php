<?php

namespace App\Http\Controllers\Site\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Daily\FoodSearchRequest;
use App\Services\Daily\FoodView;
use App\Services\Site\MealCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** "المطاعم" of "متابعتي": what restaurants and brands sell, judged for the person, and logged from its sheet. */
class FoodController extends Controller
{
    public function index(FoodSearchRequest $request, FoodView $view): View
    {
        return view('site.pages.account.food', $view->for($request->user(), $request));
    }

    /** The sheet of one meal (a fragment the page puts in its dialog). */
    public function meal(Request $request, int $meal, MealCatalog $catalog, FoodView $view): View
    {
        $facts = $catalog->find($meal);
        // The Syrian kitchen is general information, not logged.
        abort_if($facts === null || $facts->platform, 404);

        return view('site.components.daily.meal-sheet', $view->sheet($request->user(), $facts));
    }
}
