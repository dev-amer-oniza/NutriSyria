<?php

namespace App\Http\Controllers\Site\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Daily\WeightRequest;
use App\Http\Requests\Profile\ActivityPartRequest;
use App\Http\Requests\Profile\BodyPartRequest;
use App\Http\Requests\Profile\GoalRequest;
use App\Http\Requests\Profile\HealthStepRequest;
use App\Services\Consultations\ConsultationService;
use App\Services\Daily\Weighing;
use App\Services\Nutrition\Criteria\PersonalCriteria;
use App\Services\Nutrition\ProfileUndo;
use App\Services\Nutrition\ProfileView;
use App\Services\Nutrition\UserProfileService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "ملفي": the goal, the body and the activity one question at a time, the allergies, and what the
 * day needs from them. Every change says what became of the needs, with "تراجع".
 */
class ProfileController extends Controller
{
    public function __construct(
        private readonly UserProfileService $profiles,
        private readonly PersonalCriteria $criteria,
        private readonly ProfileUndo $undo,
    ) {}

    public function show(Request $request, ProfileView $view, ConsultationService $consultations): View|RedirectResponse
    {
        // Someone with a nutritionist keeps their own page, with the plan (its look comes later).
        $consultation = $consultations->current($request->user());
        if ($consultation?->isAccepted()) {
            $request->session()->reflash();

            return redirect()->route('site.criteria');
        }

        return view('site.pages.account.profile', ['consultation' => $consultation, ...$view->for($request->user())]);
    }

    public function body(BodyPartRequest $request): RedirectResponse
    {
        return $this->change($request, 'حفظنا', function () use ($request) {
            $this->undo->keep($request->user(), $request->fields());
            $this->profiles->saveBody($request->user(), $request->validated());
        });
    }

    public function weight(WeightRequest $request, Weighing $weighing): RedirectResponse
    {
        return $this->change($request, 'سجّلنا وزنك', function () use ($request, $weighing) {
            $this->undo->keepWeight($request->user());
            $weighing->record($request->user(), $request->kilograms());
        });
    }

    public function activity(ActivityPartRequest $request): RedirectResponse
    {
        return $this->change($request, 'حفظنا', function () use ($request) {
            $this->undo->keep($request->user(), $request->fields());
            $this->profiles->saveActivity($request->user(), $request->activity());
        });
    }

    public function goal(GoalRequest $request, Weighing $weighing): RedirectResponse
    {
        $user = $request->user();
        $same = $user->profile?->goal === $request->goal();

        return $this->change($request, $same ? 'حفظنا وزن الهدف' : 'حفظنا هدفك', function () use ($user, $request, $weighing) {
            $this->undo->keep($user, ProfileUndo::GOAL);
            $this->profiles->saveActivity($user, ['goal' => $request->goal()->value]);
            $weighing->setGoal($user, $request->goalKilograms());
        }, sayNeeds: ! $same);
    }

    public function allergies(HealthStepRequest $request): RedirectResponse
    {
        $chosen = $request->allergens();
        $this->undo->keep($request->user(), ProfileUndo::HEALTH);
        $this->profiles->saveHealth($request->user(), $chosen);

        return $this->toProfile($chosen ? 'حفظنا حساسيتك، ورح ننبّهك بالوجبات اللي فيها.' : 'حفظنا، ما عندك حساسية.');
    }

    public function destroyHealth(Request $request): RedirectResponse
    {
        $this->profiles->deleteHealth($request->user());
        $this->undo->forget();

        return redirect()->route('site.profile')->with('status', 'حذفنا بياناتك الصحية.');
    }

    public function undo(Request $request): RedirectResponse
    {
        $done = $this->undo->back($request->user());

        return redirect()->route('site.profile')
            ->with($done ? 'status' : 'error', $done ? 'رجّعنا كل شي متل ما كان.' : 'ما في تعديل نرجع عنه.');
    }

    /** Saves, then says what the day needs now, if that moved. */
    private function change(Request $request, string $done, Closure $save, bool $sayNeeds = true): RedirectResponse
    {
        $before = $this->needs($request);
        $save();
        $after = $this->needs($request);

        return $this->toProfile($done.match (true) {
            ! $sayNeeds || $after === null => '.',
            $before === null => '، وصار احتياجك '.number_format($after).' سعرة.',
            $before === $after => '، واحتياجك ما تغيّر.',
            default => '، وصار احتياجك '.number_format($after).' سعرة بدل '.number_format($before).'.',
        });
    }

    private function needs(Request $request): ?int
    {
        $kcal = $this->criteria->for($request->user())?->get('energy_kcal')?->value;

        return $kcal === null ? null : (int) round($kcal);
    }

    private function toProfile(string $message): RedirectResponse
    {
        return redirect()->route('site.profile')->with('status', $message)
            ->with('undo', ['url' => route('site.profile.undo', absolute: false), 'method' => 'POST']);
    }
}
