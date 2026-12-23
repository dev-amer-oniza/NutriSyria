<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\FoodSourceStatus;
use App\Enums\ValueQualifier;
use App\Filament\Clusters\FoodDatabase\Resources\Food\Pages\ListFood;
use App\Models\DataSource;
use App\Models\Food;
use App\Models\FoodForm;
use App\Models\FoodNutrientValue;
use App\Models\FoodPortion;
use App\Models\FoodSourceRecord;
use App\Models\MeasureUnit;
use App\Models\Nutrient;
use App\Services\Export\FoodExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class FoodExportTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Nutrient> */
    private array $nutrients = [];

    private DataSource $usda;

    private FoodForm $raw;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['energy_kcal' => ['الطاقة', 'kcal'], 'protein_g' => ['البروتين', 'g'], 'fat_g' => ['الدهون', 'g'], 'carbohydrate_g' => ['الكربوهيدرات', 'g'], 'fiber_g' => ['الألياف', 'g']] as $code => [$name, $unit]) {
            $this->nutrients[$code] = Nutrient::create(['code' => $code, 'name_ar' => $name, 'name_en' => $code, 'unit' => $unit, 'group' => 'proximates', 'display_order' => count($this->nutrients)]);
        }
        $this->usda = DataSource::firstOrCreate(['code' => 'usda_fdc_sr_legacy'], ['name' => 'USDA SR Legacy', 'type' => 'usda_fdc', 'priority' => 100]);
        $this->raw = FoodForm::firstOrCreate(['code' => 'raw'], ['name_ar' => 'نيء']);
    }

    public function test_the_file_holds_each_record_with_its_source_form_nutrients_and_warnings(): void
    {
        $lentils = $this->record('عدس', '172420', ['energy_kcal' => 352, 'protein_g' => 24.6, 'fat_g' => 0, 'carbohydrate_g' => 63.4]);
        $this->record('برغل', '170285', ['energy_kcal' => 342, 'protein_g' => 12.3, 'carbohydrate_g' => 75.9], FoodSourceStatus::PendingReview);
        FoodNutrientValue::create(['food_source_record_id' => $lentils->id, 'nutrient_id' => $this->nutrients['fiber_g']->id, 'amount_per_100g' => null, 'unit' => 'g', 'value_qualifier' => ValueQualifier::Trace]);
        Food::create(['name_ar' => 'سماق']);

        $foods = $this->export()['الأغذية'];
        $this->assertSame(['برغل', 'سماق', 'عدس'], array_column($foods, 'الغذاء'));

        [$bulgur, $sumac, $row] = $foods;
        $this->assertSame(['نيء', 'معتمد', 'USDA SR Legacy', '172420'], [$row['الشكل'], $row['الحالة'], $row['المصدر'], $row['الرقم في المصدر']]);
        $this->assertSame('24.6', $row['البروتين (g)']);
        $this->assertSame('0', $row['الدهون (g)'], 'a measured zero is written');
        $this->assertSame(ValueQualifier::Trace->getLabel(), $row['الألياف (g)']);

        $this->assertSame('قيد المراجعة', $bulgur['الحالة']);
        $this->assertNull($bulgur['الدهون (g)'], 'an unknown figure is empty, not zero');
        $this->assertStringContainsString('ناقص: الدهون', $bulgur['التنبيهات']);

        $this->assertSame('بلا أي سجل', $sumac['الحالة']);
        $this->assertNull($sumac['المصدر']);
    }

    public function test_portions_say_which_unit_still_needs_a_default(): void
    {
        $tomato = $this->record('بندورة', '170457', ['energy_kcal' => 18, 'protein_g' => 0.9, 'fat_g' => 0.2, 'carbohydrate_g' => 3.9]);
        $piece = MeasureUnit::firstOrCreate(['code' => 'piece'], ['name_ar' => 'حبة', 'name_en' => 'piece', 'dimension' => 'count']);
        $cup = MeasureUnit::firstOrCreate(['code' => 'cup'], ['name_ar' => 'كوب', 'name_en' => 'cup', 'dimension' => 'household']);
        foreach ([[$piece, 'small', 91], [$piece, 'large', 182], [$cup, null, 180]] as [$unit, $text, $grams]) {
            FoodPortion::create(['food_id' => $tomato->food_id, 'food_source_record_id' => $tomato->id, 'measure_unit_id' => $unit->id, 'amount' => 1, 'gram_weight' => $grams, 'description' => $text]);
        }

        $file = $this->export();
        $this->assertSame('حبة', $file['الأغذية'][0]['حصص تحتاج اختيار افتراضية']);
        $this->assertSame('3', $file['الأغذية'][0]['عدد الحصص']);

        $asked = array_column($file['الحصص'], 'تحتاج اختيار افتراضية', 'الوزن (غ)');
        ksort($asked);
        $this->assertSame([91 => 'نعم', 180 => null, 182 => 'نعم'], $asked);
        $this->assertSame(['نيء'], array_values(array_unique(array_column($file['الحصص'], 'الشكل'))));
    }

    public function test_every_value_is_listed_with_its_range_and_the_sources_are_counted(): void
    {
        $lentils = $this->record('عدس', '172420', ['protein_g' => 24.6]);
        $this->record('أرز', '169756', ['protein_g' => 7.1], FoodSourceStatus::Rejected);
        $lentils->nutrientValues()->first()->update(['min_amount' => 22, 'max_amount' => 27, 'sample_count' => 12]);

        $file = $this->export();
        $value = collect($file['تفاصيل القيم'])->firstWhere('الغذاء', 'عدس');
        $this->assertSame(['24.6', '22', '27', '12'], [$value['القيمة لكل 100 غ'], $value['أقل قيمة'], $value['أعلى قيمة'], $value['عدد العينات']]);
        $this->assertCount(2, $file['تفاصيل القيم']);

        $source = collect($file['المصادر'])->firstWhere('المصدر', 'USDA SR Legacy');
        $this->assertSame(['2', '1'], [$source['عدد السجلات'], $source['المعتمد منها']]);
    }

    public function test_more_foods_do_not_mean_more_queries(): void
    {
        $this->record('عدس', '1', ['protein_g' => 24.6]);
        $one = $this->queries();
        foreach (range(2, 15) as $i) {
            $this->record("غذاء {$i}", (string) $i, ['protein_g' => $i, 'fat_g' => 1]);
        }
        $this->assertSame($one, $this->queries());
    }

    public function test_whoever_builds_the_food_database_downloads_it_and_nobody_else(): void
    {
        $this->record('عدس', '172420', ['protein_g' => 24.6]);
        $this->get(route('foods.export'))->assertRedirect();

        $this->signInAs();
        Livewire::test(ListFood::class)->assertActionVisible('export')->assertActionHasUrl('export', route('foods.export'));
        $response = $this->get(route('foods.export'))->assertOk()->assertDownload(app(FoodExport::class)->fileName());
        // A test never sends the response, so the file it would delete after sending is still there.
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_other_roles_get_a_404(): void
    {
        $this->signInAs(Access::REVIEWER);
        $this->get(route('foods.export'))->assertNotFound();
    }

    private function record(string $food, string $ref, array $values, FoodSourceStatus $status = FoodSourceStatus::Active): FoodSourceRecord
    {
        $record = FoodSourceRecord::create([
            'food_id' => Food::create(['name_ar' => $food])->id, 'food_form_id' => $this->raw->id, 'data_source_id' => $this->usda->id,
            'external_ref' => $ref, 'status' => $status,
        ]);
        foreach ($values as $code => $amount) {
            FoodNutrientValue::create(['food_source_record_id' => $record->id, 'nutrient_id' => $this->nutrients[$code]->id, 'amount_per_100g' => $amount, 'unit' => $this->nutrients[$code]->unit]);
        }

        return $record;
    }

    private function queries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->export();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /** @return array<string, list<array<string, ?string>>> each sheet's rows by header, as Excel reads them */
    private function export(): array
    {
        $path = tempnam(sys_get_temp_dir(), 'test');
        app(FoodExport::class)->save($path);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));

        $file = [];
        $n = 0;
        foreach (simplexml_load_string($zip->getFromName('xl/workbook.xml'))->sheets->sheet as $sheet) {
            $rows = [];
            $headers = [];
            foreach (simplexml_load_string($zip->getFromName('xl/worksheets/sheet'.(++$n).'.xml'))->sheetData->row as $row) {
                $cells = [];
                foreach ($row->c as $cell) {
                    $cells[preg_replace('/\d+/', '', (string) $cell['r'])] = isset($cell->is) ? (string) $cell->is->t : (string) $cell->v;
                }
                if ($headers === []) {
                    $headers = $cells;
                } else {
                    $rows[] = array_combine($headers, array_map(fn (string $column) => $cells[$column] ?? null, array_keys($headers)));
                }
            }
            $file[(string) $sheet['name']] = $rows;
        }
        $zip->close();
        unlink($path);

        return $file;
    }
}
