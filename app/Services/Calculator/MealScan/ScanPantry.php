<?php

namespace App\Services\Calculator\MealScan;

use App\Models\FoodSourceRecord;
use App\Services\Site\Kitchen\KitchenIngredientCatalog;
use App\Services\Site\PublicCatalogCache;
use Illuminate\Support\Facades\DB;

/**
 * "لائحة المونة": what the model may choose a plate's ingredients from. One entry per food and
 * form (the calculator's own catalog lists it highest priority first, so the first is the one
 * used), keyed "r{record id}", with what the checks need: energy and fat in 100 g. Built once per
 * catalog version, like the catalog itself.
 */
class ScanPantry
{
    public function __construct(
        private readonly KitchenIngredientCatalog $catalog,
        private readonly PublicCatalogCache $cache,
    ) {}

    /**
     * @return array<string, array{id: int, name: string, name_en: string, form: ?string, search: string, kcal: float, fat: float,
     *     units: list<array{id: int, name: string, grams: ?float, choices: list<array{id: int, label: string, grams: float}>, default: ?int}>}>
     */
    public function all(): array
    {
        return $this->cache->remember('scan.pantry', function (): array {
            $first = [];
            foreach ($this->catalog->all() as $item) {
                $first[$item['name'].'|'.$item['form']] ??= $item;
            }
            $ids = array_column($first, 'id');

            $english = FoodSourceRecord::query()->whereKey($ids)->with('food:id,name_en')->get()
                ->mapWithKeys(fn (FoodSourceRecord $r) => [(int) $r->id => (string) $r->food?->name_en]);
            $values = [];
            DB::table('food_nutrient_values')
                ->join('nutrients', 'nutrients.id', '=', 'food_nutrient_values.nutrient_id')
                ->whereIn('food_nutrient_values.food_source_record_id', $ids)
                ->whereIn('nutrients.code', ['energy_kcal', 'protein_g', 'fat_g', 'carbohydrate_g'])
                ->get(['food_nutrient_values.food_source_record_id as record', 'nutrients.code as code', 'food_nutrient_values.amount_per_100g as amount'])
                ->each(function (object $row) use (&$values) {
                    $values[(int) $row->record][(string) $row->code] = (float) $row->amount;
                });

            $pantry = [];
            foreach ($first as $item) {
                $v = $values[$item['id']] ?? [];
                $fat = $v['fat_g'] ?? 0.0;
                $pantry['r'.$item['id']] = $item + [
                    'name_en' => $english[$item['id']] ?? '',
                    'fat' => $fat,
                    // Energy as given, or worked out from the three (the gap filler's rule).
                    'kcal' => $v['energy_kcal'] ?? 4 * ($v['protein_g'] ?? 0) + 9 * $fat + 4 * ($v['carbohydrate_g'] ?? 0),
                ];
            }

            return $pantry;
        });
    }

    /** The list as the model reads it: one short line each ("r12 = عدس (مسلوق) / Lentils"). */
    public static function text(array $pantry): string
    {
        $lines = [];
        foreach ($pantry as $key => $item) {
            $lines[] = $key.' = '.$item['name'].($item['form'] ? ' ('.$item['form'].')' : '')
                .($item['name_en'] !== '' ? ' / '.$item['name_en'] : '');
        }

        return implode("\n", $lines);
    }
}
