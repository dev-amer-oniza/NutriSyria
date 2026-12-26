<?php

namespace Tests\Feature;

use App\Enums\ConfidenceLevel;
use App\Enums\FoodSourceStatus;
use App\Enums\NutrientValueMethod;
use App\Enums\ValueQualifier;
use App\Filament\Clusters\FoodDatabase\Resources\Food\Resources\FoodSourceRecords\Pages\CreateFoodSourceRecord;
use App\Filament\Clusters\FoodDatabase\Resources\Food\Resources\FoodSourceRecords\Pages\EditFoodSourceRecord;
use App\Models\DataSource;
use App\Models\Food;
use App\Models\FoodForm;
use App\Models\FoodNutrientValue;
use App\Models\FoodSourceRecord;
use App\Models\Nutrient;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A food's numbers on its source record, a short row for each nutrient (the owner's decision): all
 * of them listed, an empty one is not known and is not kept, never a zero.
 */
class NutrientRowsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Nutrient> */
    private array $nutrients = [];

    private FoodSourceRecord $oil;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['energy_kcal', 'الطاقة', 'kcal'], ['protein_g', 'البروتين', 'g'], ['fat_g', 'الدهون الكلية', 'g'], ['iron_mg', 'الحديد', 'mg']] as $i => [$code, $name, $unit]) {
            $this->nutrients[$code] = Nutrient::create(['code' => $code, 'name_ar' => $name, 'name_en' => $code, 'unit' => $unit, 'group' => 'x', 'display_order' => ($i + 1) * 10]);
        }
        $source = DataSource::create(['code' => 'usda_fdc_sr_legacy', 'name' => 'USDA SR Legacy', 'type' => 'usda_fdc']);
        $form = FoodForm::create(['code' => 'as_sold', 'name_ar' => 'كما يُباع', 'name_en' => 'as sold']);
        $this->oil = FoodSourceRecord::create(['food_id' => Food::create(['name_ar' => 'زيت زيتون'])->id, 'data_source_id' => $source->id,
            'food_form_id' => $form->id, 'external_ref' => '171413', 'status' => FoodSourceStatus::Active]);
        // Written fat first: the rows follow the nutrients' own order.
        $this->value('fat_g', 100);
        $this->value('energy_kcal', 884, ['method' => NutrientValueMethod::Laboratory, 'confidence_level' => ConfidenceLevel::Verified]);
        $this->signInAs();
    }

    /** @param  array<string, mixed>  $more */
    private function value(string $code, ?float $amount, array $more = []): FoodNutrientValue
    {
        return FoodNutrientValue::create(['food_source_record_id' => $this->oil->id, 'nutrient_id' => $this->nutrients[$code]->id,
            'amount_per_100g' => $amount, 'unit' => $this->nutrients[$code]->unit, ...$more]);
    }

    private function page(): Testable
    {
        return Livewire::test(EditFoodSourceRecord::class, ['record' => $this->oil->id, 'parentRecord' => $this->oil->food])->assertOk();
    }

    /** The key a nutrient's row has on the page. */
    private function row(Testable $page, string $code): string
    {
        $rows = array_column($page->get('data.nutrientValues'), 'nutrient_id');

        return array_keys($page->get('data.nutrientValues'))[array_search($this->nutrients[$code]->id, $rows, true)];
    }

    private function kept(string $code): ?FoodNutrientValue
    {
        return FoodNutrientValue::query()->where('food_source_record_id', $this->oil->id)->where('nutrient_id', $this->nutrients[$code]->id)->first();
    }

    public function test_every_nutrient_has_a_row_in_its_order_and_what_is_not_known_is_empty(): void
    {
        $old = Nutrient::create(['code' => 'old_g', 'name_ar' => 'مغذٍّ متوقف', 'name_en' => 'old', 'unit' => 'g', 'group' => 'x', 'display_order' => 5, 'is_active' => false]);

        $page = $this->page()->assertSee('الفاضي يعني غير معروف')->assertSee('الحديد')->assertDontSee('مغذٍّ متوقف');
        $rows = $page->get('data.nutrientValues');
        $this->assertSame(array_map(fn (Nutrient $n) => $n->id, array_values($this->nutrients)), array_column($rows, 'nutrient_id'));
        $this->assertSame([884.0, null, 100.0, null], array_map(fn ($v) => $v === null ? null : (float) $v, array_column($rows, 'amount_per_100g')));

        // One no longer listed for new records still shows where a record has it.
        FoodNutrientValue::create(['food_source_record_id' => $this->oil->id, 'nutrient_id' => $old->id, 'amount_per_100g' => 3, 'unit' => 'g']);
        $this->page()->assertSee('مغذٍّ متوقف');
    }

    public function test_a_corrected_number_is_saved_and_the_empty_ones_are_not_kept(): void
    {
        $untouched = $this->kept('fat_g')->updated_at;
        $this->travel(5)->minutes();

        $page = $this->page();
        $page->set("data.nutrientValues.{$this->row($page, 'energy_kcal')}.amount_per_100g", '800')
            ->set("data.nutrientValues.{$this->row($page, 'iron_mg')}.amount_per_100g", '0.56')
            ->call('save')->assertHasNoFormErrors();

        $energy = $this->kept('energy_kcal');
        $this->assertSame(800.0, (float) $energy->amount_per_100g);
        $this->assertSame([NutrientValueMethod::Laboratory, ConfidenceLevel::Verified], [$energy->method, $energy->confidence_level]);
        $iron = $this->kept('iron_mg');
        $this->assertSame([0.56, 'mg', NutrientValueMethod::Imported, ConfidenceLevel::Reference],
            [(float) $iron->amount_per_100g, $iron->unit, $iron->method, $iron->confidence_level]);
        // Protein stays not known: no row, no zero. What was not touched is not written again.
        $this->assertNull($this->kept('protein_g'));
        $this->assertEquals($untouched, $this->kept('fat_g')->updated_at);

        // The page goes on from what is saved: a second save adds nothing.
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame(3, FoodNutrientValue::count());
    }

    public function test_an_emptied_number_is_not_known_any_more_and_a_zero_is_a_zero(): void
    {
        $page = $this->page();
        $page->set("data.nutrientValues.{$this->row($page, 'energy_kcal')}.amount_per_100g", '')
            ->set("data.nutrientValues.{$this->row($page, 'protein_g')}.amount_per_100g", '0')
            ->call('save')->assertHasNoFormErrors();

        $this->assertNull($this->kept('energy_kcal'));
        $this->assertSame(0.0, (float) $this->kept('protein_g')->amount_per_100g);
        $this->assertSame(100.0, (float) $this->kept('fat_g')->amount_per_100g);
    }

    public function test_a_trace_says_so_in_place_of_the_number(): void
    {
        $this->value('protein_g', null, ['value_qualifier' => ValueQualifier::Trace]);

        $page = $this->page()->assertSee('placeholder="أثر"', false);
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame(ValueQualifier::Trace, $this->kept('protein_g')->value_qualifier);

        // A number written over it takes its place.
        $page->set("data.nutrientValues.{$this->row($page, 'protein_g')}.amount_per_100g", '0.2')->call('save')->assertHasNoFormErrors();
        $this->assertSame([0.2, null], [(float) $this->kept('protein_g')->amount_per_100g, $this->kept('protein_g')->value_qualifier]);
    }

    public function test_the_details_open_from_their_row_and_are_saved_with_the_page(): void
    {
        $page = $this->page();
        $of = fn (string $code) => TestAction::make('details')->schemaComponent('nutrientValues')->arguments(['item' => $this->row($page, $code)]);

        $page->mountAction($of('energy_kcal'))
            ->assertSee('تفاصيل الطاقة')
            ->assertSchemaStateSet(['method' => NutrientValueMethod::Laboratory, 'confidence_level' => ConfidenceLevel::Verified])
            ->fillForm(['method' => NutrientValueMethod::Measured->value, 'confidence_level' => ConfidenceLevel::Reviewed->value])
            ->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame(NutrientValueMethod::Laboratory, $this->kept('energy_kcal')->method);

        $page->callAction($of('iron_mg'), ['value_qualifier' => ValueQualifier::Trace->value, 'method' => NutrientValueMethod::Imported->value,
            'confidence_level' => ConfidenceLevel::Reference->value])->assertHasNoFormErrors();
        $page->call('save')->assertHasNoFormErrors();

        $energy = $this->kept('energy_kcal');
        $this->assertSame([884.0, NutrientValueMethod::Measured, ConfidenceLevel::Reviewed], [(float) $energy->amount_per_100g, $energy->method, $energy->confidence_level]);
        $this->assertSame([null, ValueQualifier::Trace], [$this->kept('iron_mg')->amount_per_100g, $this->kept('iron_mg')->value_qualifier]);
    }

    public function test_a_number_that_cannot_be_names_its_nutrient(): void
    {
        $page = $this->page();
        $key = "nutrientValues.{$this->row($page, 'fat_g')}.amount_per_100g";
        $page->set("data.{$key}", '-1')->call('save')->assertHasFormErrors([$key])->assertSee('الدهون الكلية');

        $this->assertSame(100.0, (float) $this->kept('fat_g')->amount_per_100g);
    }

    public function test_a_new_record_keeps_only_what_was_written(): void
    {
        $food = Food::create(['name_ar' => 'حبة البركة']);

        $page = Livewire::test(CreateFoodSourceRecord::class, ['parentRecord' => $food])
            ->fillForm(['food_form_id' => $this->oil->food_form_id, 'data_source_id' => $this->oil->data_source_id, 'external_ref' => 'x-1', 'status' => FoodSourceStatus::PendingReview->value]);
        $page->set("data.nutrientValues.{$this->row($page, 'protein_g')}.amount_per_100g", '17.8')
            ->call('create')->assertHasNoFormErrors();

        $record = FoodSourceRecord::query()->where('external_ref', 'x-1')->sole();
        $this->assertSame([[$this->nutrients['protein_g']->id, 17.8, 'g']],
            $record->nutrientValues()->get()->map(fn (FoodNutrientValue $v) => [$v->nutrient_id, (float) $v->amount_per_100g, $v->unit])->all());
    }

    public function test_the_page_asks_the_same_however_many_nutrients(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->page()->call('save')->assertHasNoFormErrors();

            return count(DB::getQueryLog());
        };
        $queries();
        $few = $queries();
        foreach (range(1, 20) as $i) {
            $nutrient = Nutrient::create(['code' => "n{$i}_mg", 'name_ar' => "معدن {$i}", 'name_en' => "n{$i}", 'unit' => 'mg', 'group' => 'x', 'display_order' => 100 + $i]);
            FoodNutrientValue::create(['food_source_record_id' => $this->oil->id, 'nutrient_id' => $nutrient->id, 'amount_per_100g' => $i, 'unit' => 'mg']);
        }

        $this->assertSame($few, $queries());
    }
}
