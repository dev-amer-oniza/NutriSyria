<?php

namespace App\Services\Export;

use App\Data\Import\ReviewFlag;
use App\Enums\Allergen;
use App\Enums\FoodSourceStatus;
use App\Models\DataSource;
use App\Models\Food;
use App\Models\FoodNutrientValue;
use App\Models\FoodPortion;
use App\Models\FoodSourceRecord;
use App\Models\Nutrient;
use App\Services\Import\BatchReview;
use App\Services\Nutrition\GramsConverter;
use App\Support\Spreadsheet\XlsxSheet;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every food in the database as one Excel file, to review the data (the owner's decision: to
 * read only, corrections are made in the panel). Four sheets: the source records with their
 * nutrients per 100 g side by side, the portions, every value with what its source says about
 * it, and the sources.
 *
 * Everything is in it, whatever its status, and a food without any record too: it is a gap to
 * see. A nutrient the source has no figure for is an EMPTY cell, never a zero. Restaurants'
 * recipes are not foods and are not here.
 */
final class FoodExport
{
    private const CHUNK = 200;

    /** @var array<int, true> portions that compete in one unit with no default chosen, by id */
    private array $undecided = [];

    public function __construct(
        private readonly BatchReview $review,
        private readonly GramsConverter $grams,
    ) {}

    public function fileName(): string
    {
        return 'nutrisyria-foods-'.now(config('site.daily.timezone'))->format('Y-m-d').'.xlsx';
    }

    public function save(string $path): void
    {
        $this->undecided = [];
        $nutrients = Nutrient::query()->orderBy('display_order')->orderBy('id')->get();

        $xlsx = new XlsxWriter;
        $foods = $xlsx->sheet('الأغذية', $this->foodColumns($nutrients), 2);
        $portions = $xlsx->sheet('الحصص', self::PORTION_COLUMNS, 2);
        $values = $xlsx->sheet('تفاصيل القيم', self::VALUE_COLUMNS, 2);
        $sources = $xlsx->sheet('المصادر', self::SOURCE_COLUMNS, 1);

        $this->writeRecords($foods, $values, $nutrients);
        $this->writePortions($portions);
        $this->writeSources($sources);
        $xlsx->save($path);
    }

    /**
     * @param  Collection<int, Nutrient>  $nutrients
     * @return array<string, int>
     */
    private function foodColumns(Collection $nutrients): array
    {
        $columns = [
            'الغذاء' => 24, 'الشكل' => 14, 'الحالة' => 14, 'التنبيهات' => 26, 'شرح التنبيهات' => 50,
            'حصص تحتاج اختيار افتراضية' => 18, 'المصدر' => 24, 'الرقم في المصدر' => 16, 'أولوية المصدر' => 10,
            'الاسم بالإنكليزية' => 26, 'أسماء أخرى' => 26, 'الاسم العلمي' => 22, 'التصنيف' => 20,
            'مسبّبات الحساسية' => 20, 'عدد الحصص' => 10, "عناصر لها رقم (من {$nutrients->count()})" => 14,
        ];
        foreach ($nutrients as $nutrient) {
            // The code keeps two nutrients of one name apart.
            $header = "{$nutrient->name_ar} ({$nutrient->unit})";
            $columns[isset($columns[$header]) ? "{$header} [{$nutrient->code}]" : $header] = 13;
        }

        return $columns + [
            'نسبة الفضلات %' => 10, 'الملاحظة' => 60, 'دفعة الاستيراد' => 24, 'راجعه' => 18, 'تاريخ المراجعة' => 14,
            'الغذاء نشط' => 10, 'رقم الغذاء' => 10, 'رقم السجل' => 10,
        ];
    }

    private const PORTION_COLUMNS = [
        'الغذاء' => 24, 'الشكل' => 14, 'الكمية' => 10, 'الوحدة' => 16, 'الوزن (غ)' => 12, 'وزن الوحدة الواحدة (غ)' => 14,
        'الوصف في المصدر' => 34, 'الافتراضية' => 12, 'تحتاج اختيار افتراضية' => 14, 'المصدر' => 24, 'حالة السجل' => 14,
        'أساس الوزن' => 16, 'درجة الثقة' => 14, 'رقم الغذاء' => 10, 'رقم السجل' => 10, 'رقم الحصة' => 10,
    ];

    private const VALUE_COLUMNS = [
        'الغذاء' => 24, 'الشكل' => 14, 'العنصر' => 30, 'القيمة لكل 100 غ' => 14, 'الوحدة' => 9, 'توضيح القيمة' => 22,
        'أقل قيمة' => 11, 'أعلى قيمة' => 11, 'عدد العينات' => 10, 'عدم اليقين %' => 10, 'الطريقة' => 22, 'درجة الثقة' => 14,
        'المصدر' => 24, 'حالة السجل' => 14, 'الملاحظة' => 50, 'رمز العنصر' => 20, 'رقم السجل' => 10,
    ];

    private const SOURCE_COLUMNS = [
        'المصدر' => 32, 'الأولوية (الأصغر أولاً)' => 14, 'نشط' => 8, 'عدد السجلات' => 12, 'المعتمد منها' => 12, 'الإصدار' => 14,
        'تاريخ النشر' => 14, 'الناشر' => 34, 'البلد' => 8, 'الترخيص' => 14, 'الرابط' => 34, 'طريقة ذكر المصدر' => 60, 'الرمز' => 26,
    ];

    /**
     * One pass over the database fills two sheets: a line per record, and a line per value.
     *
     * @param  Collection<int, Nutrient>  $nutrients
     */
    private function writeRecords(XlsxSheet $foodSheet, XlsxSheet $valueSheet, Collection $nutrients): void
    {
        $lines = DB::table('foods as f')
            ->leftJoin('food_source_records as r', 'r.food_id', '=', 'f.id')
            ->leftJoin('data_sources as s', 's.id', '=', 'r.data_source_id')
            ->orderBy('f.name_ar')->orderBy('f.id')->orderBy('r.food_form_id')->orderBy('s.priority')->orderBy('r.id')
            ->get(['f.id as food_id', 'r.id as record_id']);

        foreach ($lines->chunk(self::CHUNK) as $chunk) {
            $foods = Food::with(['category', 'aliases'])->findMany($chunk->pluck('food_id')->unique()->all())->keyBy('id');
            $records = FoodSourceRecord::with(['foodForm', 'dataSource', 'importBatch', 'reviewedBy', 'nutrientValues.nutrient'])
                ->withCount('portions')
                ->findMany($chunk->pluck('record_id')->filter()->all())->keyBy('id');
            $undecided = $this->undecidedUnits($records);

            foreach ($chunk as $line) {
                $food = $foods->get($line->food_id);
                if ($food === null) {
                    continue;   // deleted while the file was being written
                }
                $record = $line->record_id === null ? null : $records->get($line->record_id);
                $foodSheet->row($this->foodRow($food, $record, $nutrients, $undecided[$record->id ?? 0] ?? null));
                if ($record !== null) {
                    $this->writeValues($valueSheet, $food, $record);
                }
            }
        }
    }

    /**
     * @param  Collection<int, Nutrient>  $nutrients
     * @return list<string|int|float|null>
     */
    private function foodRow(Food $food, ?FoodSourceRecord $record, Collection $nutrients, ?string $undecided): array
    {
        $flags = $record ? $this->review->flagsFor($record) : [];
        $values = $record ? $record->nutrientValues->keyBy('nutrient_id') : collect();

        return [
            $food->name_ar,
            $record?->foodForm?->name_ar,
            $record ? $record->status->getLabel() : 'بلا أي سجل',
            implode('، ', array_map(fn (ReviewFlag $f) => $f->label, $flags)),
            implode("\n", array_map(fn (ReviewFlag $f) => $f->detail, $flags)),
            $undecided,
            $record?->dataSource?->name,
            $record?->external_ref,
            $record?->dataSource?->priority,
            $food->name_en,
            $food->aliases->pluck('name_ar')->implode('، '),
            $food->scientific_name,
            $food->category?->name_ar,
            $this->allergens($food),
            $record ? (int) $record->getAttribute('portions_count') : null,
            $record ? $values->whereNotNull('amount_per_100g')->count() : null,
            ...$nutrients->map(fn (Nutrient $n) => $this->figure($values->get($n->id)))->all(),
            self::number($record?->refuse_pct),
            $record?->notes,
            $record?->importBatch?->original_filename,
            $record?->reviewedBy?->name,
            $record?->reviewed_at?->format('Y-m-d'),
            self::yesNo($food->is_active),
            $food->id,
            $record?->id,
        ];
    }

    private function writeValues(XlsxSheet $sheet, Food $food, FoodSourceRecord $record): void
    {
        $values = $record->nutrientValues->sortBy(fn (FoodNutrientValue $v) => [$v->nutrient->display_order ?? PHP_INT_MAX, $v->id]);
        foreach ($values as $value) {
            $sheet->row([
                $food->name_ar,
                $record->foodForm?->name_ar,
                $value->nutrient?->name_ar,
                self::number($value->amount_per_100g),
                $value->unit,
                $value->value_qualifier?->getLabel(),
                self::number($value->min_amount),
                self::number($value->max_amount),
                $value->sample_count,
                self::number($value->measurement_uncertainty_pct),
                $value->method?->getLabel(),
                $value->confidence_level?->getLabel(),
                $record->dataSource?->name,
                $record->status->getLabel(),
                $value->notes,
                $value->nutrient?->code,
                $record->id,
            ]);
        }
    }

    private function writePortions(XlsxSheet $sheet): void
    {
        $ids = DB::table('food_portions as p')
            ->join('foods as f', 'f.id', '=', 'p.food_id')
            ->orderBy('f.name_ar')->orderBy('f.id')->orderBy('p.food_form_id')->orderBy('p.measure_unit_id')->orderBy('p.gram_weight')->orderBy('p.id')
            ->pluck('p.id');

        foreach ($ids->chunk(self::CHUNK) as $chunk) {
            $portions = FoodPortion::with(['food', 'foodForm', 'measureUnit', 'sourceRecord.dataSource'])->findMany($chunk->all())->keyBy('id');
            foreach ($chunk as $id) {
                $portion = $portions->get($id);
                if ($portion === null) {
                    continue;
                }
                $amount = (float) $portion->amount;
                $sheet->row([
                    $portion->food?->name_ar,
                    $portion->foodForm?->name_ar,
                    $amount,
                    $portion->measureUnit?->name_ar,
                    self::number($portion->gram_weight),
                    $amount > 0 ? round((float) $portion->gram_weight / $amount, 2) : null,
                    $portion->description,
                    $portion->is_default ? 'نعم' : null,
                    isset($this->undecided[$portion->id]) ? 'نعم' : null,
                    $portion->sourceRecord?->dataSource?->name,
                    $portion->sourceRecord?->status->getLabel(),
                    $portion->basis?->getLabel(),
                    $portion->confidence_level?->getLabel(),
                    $portion->food_id,
                    $portion->food_source_record_id,
                    $portion->id,
                ]);
            }
        }
    }

    private function writeSources(XlsxSheet $sheet): void
    {
        $sources = DataSource::query()->where('type', '!=', 'recipe')
            ->withCount(['foodSourceRecords', 'foodSourceRecords as approved_count' => fn ($q) => $q->where('status', FoodSourceStatus::Active)])
            ->orderBy('priority')->orderBy('name')->get();
        foreach ($sources as $source) {
            $sheet->row([
                $source->name,
                $source->priority,
                self::yesNo($source->is_active),
                (int) $source->getAttribute('food_source_records_count'),
                (int) $source->getAttribute('approved_count'),
                $source->version,
                $source->published_at?->format('Y-m-d'),
                $source->publisher,
                $source->country,
                $source->license,
                $source->url,
                $source->citation,
                $source->code,
            ]);
        }
    }

    /**
     * The units of each record that need a default portion, as the batch page asks for them
     * (BatchReview::ambiguousPortions); remembers the competing portions for their own sheet.
     *
     * @param  Collection<int, FoodSourceRecord>  $records
     * @return array<int, string> by record id
     */
    private function undecidedUnits(Collection $records): array
    {
        $usable = $records->whereIn('status', [FoodSourceStatus::PendingReview, FoodSourceStatus::Active])->pluck('id')->all();
        $out = [];
        foreach ($this->grams->ambiguousUnits($usable) as $recordId => $units) {
            $out[$recordId] = implode('، ', array_column($units, 'unit_name_ar'));
            foreach ($units as $unit) {
                foreach ($unit['choices'] as $choice) {
                    $this->undecided[$choice['id']] = true;
                }
            }
        }

        return $out;
    }

    /** The amount; when the source found only a trace, that; and an empty cell when it says nothing. */
    private function figure(?FoodNutrientValue $value): string|float|null
    {
        return self::number($value?->amount_per_100g) ?? $value?->value_qualifier?->getLabel();
    }

    private function allergens(Food $food): string
    {
        if ($food->allergens) {
            $names = array_map(fn (string $code) => Allergen::tryFrom($code)?->label() ?? $code, $food->allergens);

            return implode('، ', $names).($food->allergens_checked ? '' : ' (لم تُفحص)');
        }

        return $food->allergens_checked ? 'لا شيء' : 'لم تُفحص';
    }

    private static function number(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    private static function yesNo(bool $value): string
    {
        return $value ? 'نعم' : 'لا';
    }
}
