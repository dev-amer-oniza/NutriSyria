<?php

namespace App\Services\Nutrition;

use App\Enums\ServingUnit;

/**
 * The outcome of one RecipeCalculator::calculate() call. Carries absolute totals plus the
 * three derived views (per 100g before cooking, per 100g after cooking, per serving) —
 * see the discussion with the user: "after cooking" is the one that gets saved as the
 * official value; the others are sanity-check / informational views only.
 */
final readonly class RecipeAnalysisResult
{
    /** The key of contributions() that holds each ingredient's grams rather than a nutrient. */
    public const GRAMS = 'grams';

    /**
     * @param  array<int, array{nutrient: array, amount: ?float, missing_from: string[], borrowed?: array<string, string>, computed?: string[], by_line?: list<array{label: string, amount: float, after: bool}>}>  $totals
     *                                                                                                                                                                                                                       absolute amount for the WHOLE recipe, keyed by nutrient_id
     */
    public function __construct(
        public array $totals,
        public float $gramsBeforeCooking,
        public float $gramsTotal,
        public ?float $weightBeforeCookingG,
        public ?float $weightAfterCookingG,
        public float $servings,
        public ?string $weightWarning,
        /** @var list<array{label: string, problem: ?string}> lines with unknown grams, left out of every total */
        public array $unconvertedIngredients = [],
        /** @var list<array{label: string, amount: float, after: bool}> each ingredient's grams, grouped as by_line */
        public array $lineGrams = [],
        /** @var list<string> the labels that are the brand's own preparations */
        public array $preparations = [],
        /** @var list<array<string, mixed>> the lines all of this was added up from, as RecipeCalculator took them (RecipeBreakdown) */
        public array $ingredients = [],
    ) {}

    /** Grams added after cooking (garnish, oil on top): weighed as they are, never cooked. */
    public function gramsAddedAfterCooking(): float
    {
        return $this->gramsTotal - $this->gramsBeforeCooking;
    }

    /** Per 100g of the ingredient weights themselves (sanity view — should track the absolute totals closely). */
    public function per100gRaw(): array
    {
        return $this->scale($this->gramsTotal > 0 ? 100 / $this->gramsTotal : null);
    }

    /** Per 100g of the stated pre-cook weight. Diverges from per100gRaw() only if that weight was entered inaccurately. */
    public function per100gBeforeCooking(): array
    {
        return $this->scale($this->weightBeforeCookingG > 0 ? 100 / $this->weightBeforeCookingG : null);
    }

    /** Per 100g AS SERVED. This is the official value to store — water loss during cooking concentrates nutrients. */
    public function per100gAfterCooking(): array
    {
        return $this->scale($this->weightAfterCookingG > 0 ? 100 / $this->weightAfterCookingG : null);
    }

    public function perServing(): array
    {
        return $this->scale($this->servings > 0 ? 1 / $this->servings : null);
    }

    /** How many ingredient values were filled from another source or computed (energy from macronutrients). */
    public function filledValueCount(): int
    {
        return array_sum(array_map(fn (array $row) => count($row['borrowed'] ?? []) + count($row['computed'] ?? []), $this->totals));
    }

    public function hasWeightAfterCooking(): bool
    {
        return $this->weightAfterCookingG !== null && $this->weightAfterCookingG > 0;
    }

    /** An ingredient with unknown grams would silently understate every value, so it blocks approval. */
    public function canSaveOfficialValue(): bool
    {
        return $this->hasWeightAfterCooking() && $this->unconvertedIngredients === [];
    }

    /**
     * Protein, carbohydrate and fat together heavier than the dish itself: a weight or a count
     * typed wrong, which no approval may turn into official values (the owner's decision 12a). One
     * percent over is only rounding: pure oil is all fat. Null when the numbers can be true.
     *
     * A preparation that is itself heavier inside than it weighs comes first, by its name, however
     * light the rest of the meal makes it (yoghurt with it would hide the mistake): the wrong
     * weight is on its page, and no meal with it is approved until it is put right (the owner's
     * decision).
     */
    public function impossible(ServingUnit $unit): ?string
    {
        if ($preparation = $this->impossiblePreparation()) {
            return "رقم مستحيل: كل 100 غ من تحضير «{$preparation['name']}» فيها ".RecipeDiff::number(round($preparation['per100g'])).' غ مغذيات';
        }
        if (! $this->hasWeightAfterCooking() || ! self::cannotHold($this->weightAfterCookingG, $macros = $this->macros())) {
            return null;
        }

        return 'رقم مستحيل: '.RecipeDiff::number(round($macros / $this->servings)).' غ مغذيات ب'
            .$unit->weighing(RecipeDiff::number(round($this->weightAfterCookingG / $this->servings, 1)).' غ');
    }

    /** Protein, carbohydrate and fat of the whole recipe, in grams. */
    public function macros(): float
    {
        return array_sum(array_map(fn (array $row) => (float) $row['amount'], $this->macroRows()));
    }

    /** A weight that cannot hold these macros; one percent over is only rounding. */
    public static function cannotHold(float $grams, float $macros): bool
    {
        return $macros > $grams * 1.01;
    }

    /**
     * The first preparation in it that holds more macros than it weighs: its weight, or a food's
     * amount, is typed wrong on its own page.
     *
     * @return array{name: string, per100g: float}|null
     */
    public function impossiblePreparation(): ?array
    {
        $sum = fn (array $lines, string $name): float => array_sum(array_column(
            array_filter($lines, fn (array $line) => $line['label'] === $name), 'amount'));

        foreach ($this->preparations as $name) {
            $grams = $sum($this->lineGrams, $name);
            $macros = array_sum(array_map(fn (array $row) => $sum($row['by_line'] ?? [], $name), $this->macroRows()));
            if ($grams > 0 && self::cannotHold($grams, $macros)) {
                return ['name' => $name, 'per100g' => $macros / $grams * 100];
            }
        }

        return null;
    }

    /** @return array<int, array{nutrient: array, amount: ?float, by_line?: list<array{label: string, amount: float, after: bool}>}> */
    private function macroRows(): array
    {
        return array_filter($this->totals, fn (array $row) => in_array($row['nutrient']['code'], ['protein_g', 'carbohydrate_g', 'fat_g'], true));
    }

    /**
     * What each ingredient brings to the whole recipe, by nutrient code, largest first ("من
     * أين؟", step 4). Multiplied by the same factor as the values (1 / servings for a serving),
     * they add up to the value shown: cooking changes the weight, not the fat or the salt.
     *
     * @return array<string, list<array{label: string, amount: float, after: bool}>>
     */
    public function contributions(float $factor = 1.0): array
    {
        $out = [];
        $rows = array_map(fn (array $row) => [$row['nutrient']['code'], $row['by_line'] ?? []], $this->totals);
        // The ingredients' own grams too, under GRAMS: what a plate loses without one (step 6).
        $rows[] = [self::GRAMS, $this->lineGrams];
        foreach ($rows as [$code, $byLine]) {
            $lines = array_values(array_filter(array_map(
                fn (array $line) => [...$line, 'amount' => round($line['amount'] * $factor, 4)],
                $byLine,
            ), fn (array $line) => $line['amount'] > 0));
            if ($lines) {
                usort($lines, fn (array $a, array $b) => $b['amount'] <=> $a['amount']);
                $out[$code] = $lines;
            }
        }

        return $out;
    }

    /**
     * Six decimals, as the values are stored: enough that whoever shows them rounds only once.
     *
     * @return array<int, array{nutrient: array, amount: ?float, missing_from: string[]}>
     */
    private function scale(?float $factor): array
    {
        if ($factor === null) {
            return array_map(
                fn (array $row) => [...$row, 'amount' => null],
                $this->totals,
            );
        }

        return array_map(
            fn (array $row) => [
                ...$row,
                'amount' => $row['amount'] !== null ? round($row['amount'] * $factor, 6) : null,
            ],
            $this->totals,
        );
    }

    public function toArray(): array
    {
        return [
            'totals' => $this->totals,
            'per_100g_raw' => $this->per100gRaw(),
            'per_100g_before_cooking' => $this->per100gBeforeCooking(),
            'per_100g_after_cooking' => $this->per100gAfterCooking(),
            'per_serving' => $this->perServing(),
            'grams_before_cooking' => $this->gramsBeforeCooking,
            'grams_total' => $this->gramsTotal,
            'weight_before_cooking_g' => $this->weightBeforeCookingG,
            'weight_after_cooking_g' => $this->weightAfterCookingG,
            'servings' => $this->servings,
            'weight_warning' => $this->weightWarning,
            'unconverted_ingredients' => $this->unconvertedIngredients,
            'filled_value_count' => $this->filledValueCount(),
            'has_weight_after_cooking' => $this->hasWeightAfterCooking(),
            'can_save_official_value' => $this->canSaveOfficialValue(),
        ];
    }
}
