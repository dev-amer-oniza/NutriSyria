<?php

namespace App\Services\Nutrition\Criteria;

use App\Data\Nutrition\CriteriaSheet;
use App\Data\Nutrition\CriterionValue;
use App\Enums\ConsultationStatus;
use App\Enums\CriterionSource;
use App\Enums\Goal;
use App\Models\NutritionPlan;
use App\Models\User;
use App\Models\UserCriterion;
use App\Models\UserCriterionChange;
use App\Models\UserDietTemplate;
use App\Models\UserProfile;
use App\Services\Nutrition\Plan\NutritionPlans;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * A person's final criteria: computed from their profile (CriteriaCalculator), with the
 * template and the values their nutritionist set on top. A person does not change their
 * criteria by hand; they change their profile (the owner's decision 3a). Every change is logged.
 */
class PersonalCriteria
{
    /** The sheet for a person; null while the profile is incomplete or under the minimum age. */
    public function for(User $user): ?CriteriaSheet
    {
        $sheet = $this->calculated($user);
        if (! $sheet) {
            return null;
        }
        $overrides = UserCriterion::where('user_id', $user->getKey())->get()->groupBy('criterion');

        foreach ($overrides as $key => $rows) {
            $winner = $this->winning($rows);

            if (! $winner) {
                continue;
            }

            $value = $sheet->get($key)?->overriddenBy($winner->source, $winner->value, $winner->note)
                ?? $this->activated($key, $winner);

            if ($value) {
                $sheet = $sheet->with($value);
            }
        }

        // With a nutritionist's plan that has a lunch, dishes are judged against that lunch (phase 3).
        $meal = $this->planMeal($user, $sheet);

        return $meal ? $sheet->withMeal($meal) : $sheet;
    }

    /**
     * The name of a person's template alone, for a list of people: no query a person when
     * their profile and dietTemplates are loaded.
     */
    public function templateLabel(User $user): ?string
    {
        return $this->calculated($user)?->template['label'];
    }

    /** The calculation with the nutritionist's template, before the values they set. */
    private function calculated(User $user): ?CriteriaSheet
    {
        $profile = $user->profile;
        if (! $profile?->canCalculate()) {
            return null;
        }

        $profileArray = $this->asArray($profile);
        if ($chosen = $this->chosenTemplate($user)) {
            $profileArray += ['template' => $chosen->template, 'template_source' => $chosen->source];
        }

        $sheet = (new CriteriaCalculator(config('nutrition_criteria')))->calculate($profileArray);

        return $chosen?->note ? $sheet->withTemplateNote($chosen->note) : $sheet;
    }

    /**
     * What another goal would give the same person ("ملفي", before they choose it): the plain
     * calculation, so only for someone with no nutritionist's values.
     */
    public function withGoal(UserProfile $profile, Goal $goal): ?CriteriaSheet
    {
        return $profile->canCalculate()
            ? (new CriteriaCalculator(config('nutrition_criteria')))->calculate(['goal' => $goal->value] + $this->asArray($profile))
            : null;
    }

    /** The lunch of the plan of the person's current (accepted) nutritionist link, if any (4a). */
    private function planMeal(User $user, CriteriaSheet $sheet): ?array
    {
        $meals = NutritionPlan::query()
            ->whereHas('consultation', fn ($q) => $q->where('user_id', $user->getKey())->where('status', ConsultationStatus::Accepted))
            ->value('meals');

        $energy = $sheet->get('energy_kcal')?->value;

        return $meals && $energy ? NutritionPlans::referenceMeal(is_array($meals) ? $meals : json_decode($meals, true), $energy) : null;
    }

    /**
     * The nutritionist's choice: any template from the library. Callers check the link first
     * (App\Services\Consultations\ClientWorkspace); these rules never do.
     */
    public function setTemplateByNutritionist(User $user, string $template, User $nutritionist, ?string $note = null): void
    {
        if (! array_key_exists($template, config('nutrition_criteria.templates'))) {
            throw new InvalidArgumentException("Unknown template [$template].");
        }

        $this->storeTemplate($user, CriterionSource::Nutritionist, $template, $note, $nutritionist);
    }

    /** The nutritionist lets go of the template: the person's choice (or the automatic one) applies. */
    public function resetTemplateByNutritionist(User $user, User $nutritionist): void
    {
        $this->forgetTemplate($user, CriterionSource::Nutritionist, $nutritionist);
    }

    /** The nutritionist's value (ClientWorkspace checks the link and the range first). */
    public function setByNutritionist(User $user, string $criterion, float $value, User $nutritionist, ?string $note = null): void
    {
        $this->store($user, $criterion, CriterionSource::Nutritionist, $value, $note, $nutritionist);
    }

    /** Back to the person's own value, or the calculated one. */
    public function resetByNutritionist(User $user, string $criterion, User $nutritionist): void
    {
        $this->forget($user, $criterion, CriterionSource::Nutritionist, $nutritionist);
    }

    public function clearNutritionist(User $user, ?User $by = null): void
    {
        $this->forgetTemplate($user, CriterionSource::Nutritionist, $by);

        UserCriterion::where('user_id', $user->getKey())->where('source', CriterionSource::Nutritionist)
            ->pluck('criterion')
            ->each(fn (string $criterion) => $this->forget($user, $criterion, CriterionSource::Nutritionist, $by));
    }

    /** @return array{0: float, 1: float} the range a value may take */
    public static function range(string $criterion): array
    {
        $definition = config("nutrition_criteria.criteria.$criterion")
            ?? throw new InvalidArgumentException("Unknown criterion [$criterion].");

        return $definition['range'];
    }

    private function store(User $user, string $criterion, CriterionSource $source, float $value, ?string $note, ?User $by): void
    {
        self::range($criterion);

        $row = UserCriterion::firstOrNew(['user_id' => $user->getKey(), 'criterion' => $criterion, 'source' => $source]);
        $old = $row->exists ? $row->value : null;

        $row->fill(['value' => $value, 'note' => $note, 'set_by' => $by?->getKey()])->save();
        $this->log($user, $criterion, $source, $old, $value, $by);
    }

    private function forget(User $user, string $criterion, CriterionSource $source, ?User $by): void
    {
        $row = UserCriterion::where('user_id', $user->getKey())->where('criterion', $criterion)->where('source', $source)->first();

        if ($row) {
            $row->delete();
            $this->log($user, $criterion, $source, $row->value, null, $by);
        }
    }

    private function log(User $user, string $criterion, CriterionSource $source, ?float $old, ?float $new, ?User $by, ?string $oldText = null, ?string $newText = null): void
    {
        UserCriterionChange::create([
            'user_id' => $user->getKey(), 'criterion' => $criterion, 'source' => $source,
            'old_value' => $old, 'new_value' => $new, 'old_text' => $oldText, 'new_text' => $newText,
            'changed_by' => $by?->getKey(),
        ]);
    }

    private function chosenTemplate(User $user): ?UserDietTemplate
    {
        return $user->relationLoaded('dietTemplates')
            ? $user->dietTemplates->firstWhere('source', CriterionSource::Nutritionist)
            : $user->dietTemplates()->where('source', CriterionSource::Nutritionist)->first();
    }

    private function storeTemplate(User $user, CriterionSource $source, string $template, ?string $note, ?User $by): void
    {
        $row = UserDietTemplate::firstOrNew(['user_id' => $user->getKey(), 'source' => $source]);
        $old = $row->exists ? $row->template : null;

        $row->fill(['template' => $template, 'note' => $note, 'set_by' => $by?->getKey()])->save();
        $this->log($user, 'template', $source, null, null, $by, $old, $template);
    }

    private function forgetTemplate(User $user, CriterionSource $source, ?User $by): void
    {
        $row = UserDietTemplate::where('user_id', $user->getKey())->where('source', $source)->first();

        if ($row) {
            $row->delete();
            $this->log($user, 'template', $source, null, null, $by, $row->template, null);
        }
    }

    /** @param  Collection<int, UserCriterion>  $rows */
    private function winning(Collection $rows): ?UserCriterion
    {
        return $rows->first(fn (UserCriterion $r) => $r->source === CriterionSource::Nutritionist);
    }

    /** A criterion with no default (a meal carbohydrate limit), switched on by the nutritionist. */
    private function activated(string $key, UserCriterion $row): ?CriterionValue
    {
        $definition = config("nutrition_criteria.criteria.$key");

        return $definition ? new CriterionValue(
            $key, $definition['label'], $definition['unit'], $definition['bound'], $definition['scope'],
            $definition['nutrient'], $row->value, $row->source, $row->source->label(), $row->note ?? $definition['note'] ?? null,
            kind: $row->source->kind($definition['bound'], $definition['kind'] ?? 'guidance'),
        ) : null;
    }

    private function asArray(UserProfile $profile): array
    {
        return [
            'sex' => $profile->sex->value,
            'age' => $profile->age(),
            'height_cm' => $profile->height_cm,
            'weight_kg' => $profile->weight_kg,
            ...$profile->activity(),
            'goal' => $profile->goal->value,
            'allergens' => $profile->allergies ?? [],
        ];
    }
}
