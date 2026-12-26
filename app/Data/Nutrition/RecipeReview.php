<?php

namespace App\Data\Nutrition;

use App\Enums\NutritionApprovalStatus;
use App\Enums\ServingUnit;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Nutrition\RecipeDiff;

/**
 * One meal as whoever approves it reads it in the approvals table (RecipeReviews): its values for
 * what the restaurant sells (a bag, a plate, a piece), what changed since its last
 * approval, and why it cannot be approved in one press.
 */
final readonly class RecipeReview
{
    /**
     * @param  list<string>  $missing  what the dish still lacks before it is approved (RecipeAnalysisService::missingMany)
     * @param  array<string, ?float>  $values  by nutrient code, for one sold unit; none while something of the recipe is missing: they would be wrong
     * @param  array<string, list<string>>  $partial  by nutrient code, the foods whose amount of it is not known: the value is at least that
     * @param  list<string>  $changes  since the last approval
     * @param  ?float  $wasKcal  the approved calories of one sold unit as it was approved
     * @param  string  $version  RecipeSnapshots::version of what these values were worked out from
     */
    public function __construct(
        public NutritionApprovalStatus $status,
        public ServingUnit $unit,
        public ?float $grams,
        public array $values,
        public array $partial,
        public array $missing,
        public ?string $impossible,
        public array $changes,
        public ?float $wasKcal,
        public string $version,
        public ?string $note = null,
    ) {}

    /** Nobody said which allergens it holds, so the site says that instead (approved before they were asked for). */
    public function lacksAllergens(): bool
    {
        return in_array(RecipeAnalysisService::ALLERGENS, $this->missing, true);
    }

    /** "كيس 100 غ", or "كيس" while its weight is not known. */
    public function size(): string
    {
        return $this->unit->getLabel().($this->grams !== null ? ' '.RecipeDiff::number($this->grams).' غ' : '');
    }

    /** Why it cannot become official as it is, or null. */
    public function blocker(): ?string
    {
        return $this->missing !== [] ? 'ناقصة: '.implode('، ', $this->missing) : $this->impossible;
    }

    /** One press approves it: it waits, it is complete, and its numbers can be true (the owner's decision 12a). */
    public function approvable(): bool
    {
        return $this->status->needsReview() && $this->blocker() === null;
    }

    /** Why «اعتمد» does not approve it, and where to put that right; null when it does, or it is approved already. */
    public function refusal(): ?string
    {
        return match (true) {
            $this->status === NutritionApprovalStatus::ChangesRequested => 'عليها ملاحظة مفتوحة عند المطعم. لما يعدّلها بيوصلك إشعار، أو افتح «الوصفة» وسكّر الملاحظة.',
            $this->status->needsReview() && $this->blocker() !== null => $this->blocker().'. افتح «الوصفة» لتصلّحها.',
            default => null,
        };
    }
}
