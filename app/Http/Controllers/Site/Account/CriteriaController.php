<?php

namespace App\Http\Controllers\Site\Account;

use App\Enums\OnboardingStep;
use App\Http\Controllers\Controller;
use App\Services\Consultations\ConsultationService;
use App\Services\Nutrition\Criteria\PersonalCriteria;
use App\Services\Nutrition\Plan\NutritionPlans;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "احتياجك اليومي": what a nutritionist's client reads (their numbers and plan). Anyone else who
 * follows its links goes on to "ملفي", or to the first step of the set-up they still have.
 */
class CriteriaController extends Controller
{
    public function __invoke(Request $request, PersonalCriteria $criteria, ConsultationService $consultations, NutritionPlans $plans): View|RedirectResponse
    {
        $user = $request->user();
        $profile = $user->profile;

        if (! $profile?->hasBody() || ! $profile->hasActivity()) {
            return redirect()->route('site.onboarding.show', $profile?->nextStep() ?? OnboardingStep::Body)
                ->with('status', 'أكمل ملفك أولاً لنحسب معاييرك.');
        }
        $consultation = $consultations->current($user);
        if (! $consultation?->isAccepted()) {
            $request->session()->reflash();

            return redirect()->route('site.profile');
        }

        return view('site.pages.account.criteria', [
            'profile' => $profile,
            'sheet' => $criteria->for($user),
            'bmi' => $profile->bmi(),
            // The nutritionist's plan, results only (3a), while the link lasts (4a).
            'plan' => $plans->current($consultation),
            'planBy' => $consultation->nutritionist->nutritionistProfile?->display_name ?? $consultation->nutritionist->name,
        ]);
    }
}
