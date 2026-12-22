<?php

namespace App\Data\Nutrition;

/** How well one meal fits one person (MealFitCalculator). */
final readonly class MealFit
{
    /**
     * @param  int  $level  4 suits very well … 1 not for you now (config/site.php fit_levels)
     * @param  list<string>  $reasons  why, most important first
     * @param  array{energy: ?int, protein: ?int, carbs: ?int, fat: ?int}  $share  percent of the day's needs
     * @param  array{fraction: float, grams: int, kcal: ?int, whole: bool, per100g: bool}|null  $portion  the largest plate (1, ¾, ½, ¼) within the limits; null when none suits
     * @param  list<string>  $notes  what is missing from the meal, or values we lack
     */
    public function __construct(
        public int $level,
        public array $reasons,
        public array $share,
        public ?array $portion,
        public array $notes,
        public string $template,
        /** "غداؤك في خطة أخصائيّك (14:00، 697 سعرة)" when judged against the plan's lunch */
        public ?string $basis = null,
        /** @var array<int, string> reason index => the nutrient it is about, for "من أين الدهون؟" */
        public array $causes = [],
        /** The one reason that leads, without numbers ("الدهون فيها أكثر من حصتك في الوجبة.") */
        public string $headline = '',
        /** @var array{steps: list<string>, refs: list<string>}|null "من أين هذا الحد؟" for the headline */
        public ?array $why = null,
        /** @var array{code: string, name: string, unit: string, amount: float, limit: float, over: bool, scope: string}|null the headline's figures: in the meal, and the person's share in a meal */
        public ?array $focus = null,
        /** A warning that stays in sight whatever leads: the ingredients' allergens are not all checked yet. */
        public ?string $caution = null,
    ) {}

    /** What the verdict is based on, for the person reading it. */
    public function who(): string
    {
        return 'حسب قالبك: '.$this->template.'.'.($this->basis ? ' مقارنةً ب'.$this->basis.'.' : '');
    }
}
