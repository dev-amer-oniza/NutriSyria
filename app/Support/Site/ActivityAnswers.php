<?php

namespace App\Support\Site;

use App\Enums\DailyLife;
use App\Enums\EnergyEquation;
use App\Models\UserProfile;
use App\Services\Nutrition\Criteria\SportAnswers;

/**
 * What Alpine `activityStep` starts from: the saved day, sports and goal as the questions' answers
 * (rows of one sport from before are joined), or what was just sent when the form came back with an
 * error. Shared by the set-up's activity step and "ملفي".
 */
final class ActivityAnswers
{
    /** @return array<string, mixed> */
    public static function state(UserProfile $profile): array
    {
        $exercises = config('nutrition_criteria.exercises');
        $saved = SportAnswers::fromRows($profile->exercises, $profile->training_days);
        $sent = session()->hasOldInput();
        $chosen = $sent ? array_values((array) old('sports', [])) : array_keys($saved['sports']);
        $sports = [];
        foreach ($exercises as $key => $exercise) {
            $sports[$key] = [
                'days' => (int) ($sent ? old("sport_days.$key") : ($saved['sports'][$key]['days'] ?? 0)),
                'minutes' => (int) ($sent ? old("sport_minutes.$key") : ($saved['sports'][$key]['minutes'] ?? 0)),
            ];
        }
        $days = collect(DailyLife::cases());

        return [
            'day' => old('daily_life', $profile->daily_life?->value),
            'workDays' => (int) old('work_days', $profile->work_days ?? 0) ?: null,
            'days' => $sent ? (blank(old('training_days')) ? null : (int) old('training_days')) : ($profile->daily_life ? $saved['days'] : null),
            'chosen' => $chosen,
            'sports' => $sports,
            'perHour' => self::perHour($profile),
            'max' => (int) config('nutrition_criteria.max_exercises'),
            'more' => collect($chosen)->contains(fn ($key) => empty($exercises[$key]['popular'])),
            'names' => collect($exercises)->map(fn ($e) => $e['label'])->all(),
            'asks' => collect($exercises)->map(fn ($e) => $e['ask'])->all(),
            'dayNames' => $days->mapWithKeys(fn ($d) => [$d->value => $d->label()])->all(),
            'workDayKinds' => $days->filter(fn ($d) => $d->hasWorkDays())->map(fn ($d) => $d->value)->values()->all(),
            'goal' => old('goal', $profile->goal?->value),
            'draftKey' => 'ns-draft:'.$profile->user_id.':activity',
            'sent' => $sent,
        ];
    }

    /** For the live "رياضتك بتزيد احتياجك…": each sport's extra an hour on this body. */
    private static function perHour(UserProfile $profile): array
    {
        $bmr = $profile->hasBody()
            ? EnergyEquation::Mifflin->bmr($profile->sex, $profile->age(), (float) $profile->height_cm, (float) $profile->weight_kg) : null;

        return $bmr === null ? [] : SportAnswers::extraPerHour((float) $bmr, (float) $profile->weight_kg);
    }
}
