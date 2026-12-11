<?php

namespace App\Http\Controllers\Site\Account;

use App\Exceptions\RecipeRejected;
use App\Exceptions\SavedMealRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calculator\SaveMealRequest;
use App\Http\Requests\Daily\LogMealRequest;
use App\Services\Calculator\CalculatorTrials;
use App\Services\Calculator\SavedMeals;
use App\Services\Daily\DailyLog;
use App\Services\Site\Kitchen\CustomRecipeAnalyzer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "وجباتي": the person's own meals from the calculator (SavedMeals): the list, keeping one from
 * the calculator, its photo, "أكلتها" with the values kept, and deleting one.
 */
class SavedMealController extends Controller
{
    public function index(Request $request, SavedMeals $meals, CalculatorTrials $trials): View
    {
        $user = $request->user();

        return view('site.pages.account.meals', [
            'meals' => $meals->of($user),
            'limit' => $meals->limit($user),
            'subscribed' => $trials->unlimited($user),
        ]);
    }

    /**
     * Kept from an analysis made again here, never from the page's numbers; only after the
     * person analysed it in one of their trials (as "أكلتها"), so saving is no way around them.
     */
    public function store(SaveMealRequest $request, CustomRecipeAnalyzer $analyzer, SavedMeals $meals, CalculatorTrials $trials): JsonResponse
    {
        $user = $request->user();
        if (! $trials->owns($user, $request->trial())) {
            return response()->json(['message' => 'احسب وجبتك أولاً، وبعدين احفظها.'], 422);
        }

        try {
            $result = $analyzer->analyze($request->draft(), $user, $request->startDish(), $request->mealName());
            $meal = $meals->save($user, $result, $request->draft(), $request->startDish(), $request->savedId(), $request->photoBytes(), $request->keepsPhoto());
        } catch (RecipeRejected $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (SavedMealRefused $e) {
            return response()->json(['message' => $e->getMessage(), 'full' => $e->full], 422);
        }

        return response()->json([
            'id' => $meal->id,
            'message' => $request->savedId() ? "حفظنا التعديل على «{$meal->name}»." : "انحفظت «{$meal->name}» بوجباتي.",
            'url' => route('site.my-meals'),
        ]);
    }

    /** The meal's photo, for its owner only (private disk). */
    public function photo(Request $request, int $meal, SavedMeals $meals): StreamedResponse
    {
        $saved = $meals->find($request->user(), $meal);
        $disk = Storage::disk($meals->disk());
        abort_unless($saved->photo_path !== null && $disk->exists($saved->photo_path), 404);

        return $disk->response($saved->photo_path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** "أكلتها" from the list: logged with the values kept, no new analysis (the owner's decision 4a). */
    public function eaten(LogMealRequest $request, int $meal, SavedMeals $meals, DailyLog $log): RedirectResponse
    {
        $saved = $meals->find($request->user(), $meal);

        try {
            $entry = $log->log($request->user(), $saved->facts(), $request->amount(), $request->mealType());
        } catch (InvalidArgumentException) {
            return back()->with('error', 'اختار قديش أكلت منها.');
        }

        return redirect()->route('site.daily')->with('status', "سجّلنا {$entry->name} ({$entry->meal_type->label()}).");
    }

    public function destroy(Request $request, int $meal, SavedMeals $meals): RedirectResponse
    {
        $deleted = $meals->delete($request->user(), $meal);

        return back()->with('status', "حذفنا «{$deleted->name}» من وجباتي.");
    }
}
