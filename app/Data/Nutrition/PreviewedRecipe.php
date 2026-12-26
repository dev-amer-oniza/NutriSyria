<?php

namespace App\Data\Nutrition;

use App\Enums\ServingUnit;
use App\Services\Nutrition\RecipeAnalysisResult;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Nutrition\RecipeBreakdown;

/** A dish's recipe as it is typed now, saved or not, with its numbers for one unit sold (RecipePreview::of). */
final readonly class PreviewedRecipe
{
    /** @var array<string, array{name: string, unit: string, amount: ?float, partial: list<string>}> by nutrient code, for one unit sold */
    public array $values;

    public ?RecipeBreakdown $breakdown;

    /** @var list<string> what the recipe itself still lacks, in the words the approvals table uses */
    public array $missing;

    /** Heavier inside than it weighs: a weight or an amount typed wrong. */
    public ?string $impossible;

    /**
     * What the brand made that is to be corrected, when that mistake is its own and not this meal's.
     *
     * @var array{name: string, product: bool, per100g: float}|null
     */
    public ?array $wrongMade;

    /**
     * @param  int  $unfinished  rows begun and not completed yet
     * @param  bool  $lacksAllergens  nobody said yet which of them it holds
     */
    public function __construct(
        public RecipeDraft $draft,
        public ServingUnit $unit,
        public int $unfinished,
        public ?RecipeAnalysisResult $result,
        public bool $lacksAllergens = false,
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
        $this->wrongMade = $result?->impossibleMade;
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

    /**
     * Why it could not be approved like this, or null. One already approved ($kept) is not taken
     * off the site for allergens nobody chose yet.
     */
    public function blocker(bool $kept = false): ?string
    {
        $missing = [...$this->missing, ...($this->lacksAllergens && ! $kept ? [RecipeAnalysisService::ALLERGENS] : [])];

        return $missing !== [] ? 'ناقصة: '.implode('، ', $missing) : $this->impossible;
    }

    /**
     * What is in the dish, by name, what the brand made with its own foods: "صوص (طحينة، ليمون)".
     *
     * @return list<string>
     */
    public function foods(): array
    {
        return self::named($this->breakdown->rows ?? []);
    }

    /**
     * The brand's own products in it, or inside its preparations: each said itself what it holds.
     *
     * @return list<int> their ids
     */
    public function productsInside(): array
    {
        return array_values(array_unique(array_filter([
            ...array_map(fn (RecipeLine $line) => $line->productId, $this->draft->lines),
            ...array_map(fn (array $line) => Made::id(Made::PRODUCT, $line['inside']['key'] ?? null), $this->result->ingredients ?? []),
        ])));
    }

    /**
     * @param  list<IngredientShare>  $rows
     * @return list<string>
     */
    private static function named(array $rows): array
    {
        return array_values(array_unique(array_map(
            fn (IngredientShare $row) => $row->name.($row->foods !== [] ? ' ('.implode('، ', self::named($row->foods)).')' : ''), $rows)));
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
