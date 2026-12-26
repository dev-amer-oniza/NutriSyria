<?php

namespace App\Data\Nutrition;

use App\Enums\ServingUnit;
use App\Services\Nutrition\RecipeAnalysisResult;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Nutrition\RecipeBreakdown;

/** A recipe as it is typed now, saved or not, with its numbers for one unit sold (RecipePreview::of). */
final readonly class PreviewedRecipe
{
    /** @var array<string, array{name: string, unit: string, amount: ?float, partial: list<string>}> by nutrient code, for one unit sold */
    public array $values;

    public ?RecipeBreakdown $breakdown;

    /** @var list<string> what it still lacks, in the words the approvals table uses */
    public array $missing;

    /** Heavier inside than it weighs: a weight or an amount typed wrong. */
    public ?string $impossible;

    /** The preparation to correct, when that mistake is its own and not this meal's. */
    public ?string $wrongPreparation;

    /** @param  int  $unfinished  rows begun and not completed yet */
    public function __construct(
        public RecipeDraft $draft,
        public ServingUnit $unit,
        public int $unfinished,
        public ?RecipeAnalysisResult $result,
    ) {
        $values = [];
        foreach ($result?->perServing() ?? [] as $row) {
            $values[$row['nutrient']['code']] = ['name' => $row['nutrient']['name_ar'], 'unit' => $row['nutrient']['unit'], 'amount' => $row['amount'],
                'partial' => $row['amount'] === null ? [] : array_values(array_unique($row['missing_from']))];
        }
        $this->values = $values;
        $this->breakdown = $result ? RecipeBreakdown::of($result) : null;
        $this->missing = [...($unfinished > 0 && $draft->lines !== [] ? ['سطر ما اكتمل'] : []), ...RecipeAnalysisService::missingFrom($result)];
        $this->impossible = $result?->impossible($unit);
        $this->wrongPreparation = $this->impossible !== null ? ($result->impossiblePreparation()['name'] ?? null) : null;
    }

    public function amount(string $code): ?float
    {
        return $this->values[$code]['amount'] ?? null;
    }

    /** A food's part of it is not known, so the amount is at least this. */
    public function atLeast(string $code): bool
    {
        return ($this->values[$code]['partial'] ?? []) !== [];
    }

    /** What one unit sold weighs; null until the cooked weight is written. */
    public function grams(): ?float
    {
        return $this->draft->weightAfterCookingG !== null ? $this->draft->weightAfterCookingG / $this->draft->servings : null;
    }

    /** Why it could not be approved like this, or null. */
    public function blocker(): ?string
    {
        return $this->missing !== [] ? 'ناقصة: '.implode('، ', $this->missing) : $this->impossible;
    }

    /** Something is left to do among the ingredients. */
    public function lacksRows(): bool
    {
        return $this->draft->lines === [] || $this->unfinished > 0 || ($this->result->unconvertedIngredients ?? []) !== [];
    }

    /** Or in how much was cooked. */
    public function lacksWeight(): bool
    {
        return $this->draft->weightAfterCookingG === null;
    }
}
