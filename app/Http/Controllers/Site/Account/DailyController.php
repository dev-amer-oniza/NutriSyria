<?php

namespace App\Http\Controllers\Site\Account;

use App\Enums\MealType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Daily\AmountRequest;
use App\Http\Requests\Daily\FoodRequestForm;
use App\Http\Requests\Daily\GoalWeightRequest;
use App\Http\Requests\Daily\LogMealRequest;
use App\Http\Requests\Daily\WeightRequest;
use App\Services\Consultations\ConsultationService;
use App\Services\Daily\DailyLog;
use App\Services\Daily\DailyView;
use App\Services\Daily\FoodRequests;
use App\Services\Daily\LogDay;
use App\Services\Daily\Weighing;
use App\Services\Site\MealCatalog;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

/** "يومي": the day's meals and what is left, "أكلتها" from a meal's page, the weight, and "ما لقيتها؟". */
class DailyController extends Controller
{
    public function show(Request $request, DailyView $view, ConsultationService $consultations, LogDay $logDay): View
    {
        // ?date=2026-11-24 for a past day of the week; anything odd is today.
        $date = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date'))) {
            $date = rescue(fn () => CarbonImmutable::createFromFormat('Y-m-d', $request->query('date'), config('site.daily.timezone')), null, false);
        }

        $page = $view->for($request->user(), $date ?: null);
        if ($page['day']->isToday) {
            $logDay->forget();
        }

        return view('site.pages.account.daily', [
            ...$page,
            // A nutritionist manages the profile: a weighing goes to them (Weighing::record).
            'managed' => $consultations->isManaged($request->user()),
        ]);
    }

    public function store(LogMealRequest $request, int $meal, MealCatalog $catalog, DailyLog $log, LogDay $logDay): RedirectResponse
    {
        $facts = $catalog->find($meal) ?? abort(404);
        // The Syrian kitchen is general information: only restaurants' and brands' meals are logged.
        abort_if($facts->platform, 404);

        try {
            $entry = $log->log($request->user(), $facts, $request->amount(), $request->mealType(), $request->day());
        } catch (InvalidArgumentException) {
            return back()->withErrors(['amount' => 'اختار قديش أكلت منها.']);
        }

        $logDay->forget();

        return $this->toDay($request->day())
            ->with('status', "سجّلنا {$facts->name} ({$entry->meal_type->label()}).")
            ->with('undo', ['url' => route('site.daily.destroy', $entry->id, absolute: false), 'method' => 'DELETE']);
    }

    /** The rows of "دوّر عند المطاعم" in the add sheet, as it is typed. */
    public function search(Request $request, DailyView $view): View
    {
        $text = trim(mb_substr((string) $request->string('q'), 0, 60));

        return view('site.components.daily.found', [...$view->search($text), 'text' => $text]);
    }

    /** From a day's plate to the places to eat from; the meal's sheet then opens on that day and meal (LogDay). */
    public function add(Request $request, string $day, LogDay $logDay): RedirectResponse
    {
        $logDay->keep(LogDay::parse($day) ?? abort(404), MealType::tryFrom((string) $request->query('meal')));

        return redirect()->route('site.brands');
    }

    public function update(AmountRequest $request, int $entry, DailyLog $log): RedirectResponse|Response
    {
        try {
            $changed = $log->changeAmount($request->user(), $entry, $request->amount());
        } catch (InvalidArgumentException) {
            abort_if($request->expectsJson(), 422);

            return back()->with('error', 'اختار كمية من الموجودين.');
        }
        // The page's − / + has shown it already.
        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return $this->toDay($changed->eaten_on)->with('status', "عدّلنا {$changed->name}: "
            .DailyLog::amountLabel($changed->amount, $changed->per_100g, $changed->serving_unit).'.');
    }

    public function destroy(Request $request, int $entry, DailyLog $log): RedirectResponse
    {
        $removed = $log->remove($request->user(), $entry);

        return $this->toDay($removed->eaten_on)
            ->with('status', "شلنا {$removed->name}.")
            ->with('undo', ['url' => route('site.daily.restore', $removed->id, absolute: false), 'method' => 'POST']);
    }

    public function restore(Request $request, int $entry, DailyLog $log): RedirectResponse
    {
        $back = $log->restore($request->user(), $entry);

        return $this->toDay($back->eaten_on)->with('status', "رجّعنا {$back->name}.");
    }

    private function toDay(CarbonInterface $day): RedirectResponse
    {
        $date = $day->toDateString();

        return redirect()->route('site.daily', $date === DailyLog::now()->toDateString() ? [] : ['date' => $date]);
    }

    public function weigh(WeightRequest $request, Weighing $weighing): RedirectResponse
    {
        $kg = $request->kilograms();
        $updated = $weighing->record($request->user(), $kg);

        return redirect()->route('site.daily')->with('status', $updated
            ? 'سجّلنا وزنك: '.round($kg, 1).' كغ، وحدّثنا احتياجك عليه.'
            : 'سجّلنا وزنك: '.round($kg, 1).' كغ، ووصل لأخصائيّك ليحدّث ملفك.');
    }

    public function goalWeight(GoalWeightRequest $request, Weighing $weighing): RedirectResponse
    {
        $kg = $request->goalKilograms();
        $weighing->setGoal($request->user(), $kg);

        return redirect()->route('site.daily')->with('status', $kg === null ? 'شلنا وزن الهدف.' : 'صار هدفك '.round($kg, 1).' كغ.');
    }

    public function requestFood(FoodRequestForm $request, FoodRequests $requests): RedirectResponse
    {
        $requests->request($request->user(), $request->validated('food_name'), $request->validated('ingredients'),
            MealType::from($request->validated('meal_type')), $request->day());

        return $this->toDay($request->day())->with('requested', $request->validated('food_name'));
    }
}
