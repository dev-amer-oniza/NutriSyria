<?php

namespace App\Filament\Support;

/**
 * The ten nutrients the panel's tables of numbers show, in their order, by the short names said for
 * them, with their units: the approvals table, and what each ingredient of a recipe gives.
 */
final class NutrientColumns
{
    /** code => [name, unit, colour class] */
    public const MACROS = ['energy_kcal' => ['سعرات', 'سعرة', 'ns-key-protein'], 'protein_g' => ['بروتين', 'غ', 'ns-key-protein'],
        'carbohydrate_g' => ['كارب', 'غ', 'ns-key-carbs'], 'fat_g' => ['دهون', 'غ', 'ns-key-fat']];

    public const DETAILS = ['fiber_g' => ['ألياف', 'غ', ''], 'fat_sat_g' => ['مشبعة', 'غ', ''], 'sugars_g' => ['سكريات', 'غ', ''],
        'sodium_mg' => ['صوديوم', 'ملغ', ''], 'iron_mg' => ['حديد', 'ملغ', ''], 'calcium_mg' => ['كالسيوم', 'ملغ', '']];

    public const ALL = [...self::MACROS, ...self::DETAILS];

    /** Where the macros end, a line is drawn. */
    public const FIRST_DETAIL = 'fiber_g';

    private const UNITS = ['g' => 'غ', 'mg' => 'ملغ', 'ug' => 'مكغ', 'kJ' => 'كيلوجول', 'kcal' => 'سعرة'];

    public static function unit(string $unit): string
    {
        return self::UNITS[$unit] ?? $unit;
    }
}
