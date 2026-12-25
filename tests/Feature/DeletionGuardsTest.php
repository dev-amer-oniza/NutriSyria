<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Filament\Clusters\Brands\Resources\Brands\Pages\EditBrand;
use App\Filament\Clusters\FoodDatabase\Resources\Food\FoodResource;
use App\Filament\Clusters\FoodDatabase\Resources\Food\Pages\EditFood;
use App\Filament\Clusters\FoodDatabase\Resources\Food\Pages\ListFood;
use App\Filament\Clusters\FoodDatabase\Resources\Food\Resources\FoodSourceRecords\FoodSourceRecordResource;
use App\Filament\Clusters\FoodDatabase\Resources\Food\Resources\FoodSourceRecords\Pages\EditFoodSourceRecord;
use App\Models\Brand;
use App\Models\Food;
use App\Models\FoodSourceRecord;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * Deleting what recipes are made of says why it is refused, where the database used to answer with
 * an error page; and a client goes with everything of theirs.
 */
class DeletionGuardsTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    private Food $lentil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        $this->lentil = $this->lentils->food;

        // كريمة inside مجدرة: lentils in a recipe and in a preparation.
        $cream = Preparation::create(['brand_id' => $this->brand->id, 'name' => 'كريمة', 'weight_after_g' => 100]);
        PreparationIngredient::create(['preparation_id' => $cream->id, 'food_source_record_id' => $this->lentils->id,
            'measure_unit_id' => $this->grams->id, 'amount' => 100, 'sort_order' => 1]);
        $dish = Product::create(['brand_id' => $this->brand->id, 'name' => 'مجدرة']);
        $recipe = ProductRecipe::create(['product_id' => $dish->id, 'servings' => 2, 'weight_after_cooking_g' => 500]);
        ProductRecipeIngredient::create(['product_recipe_id' => $recipe->id, 'food_source_record_id' => $this->lentils->id,
            'measure_unit_id' => $this->grams->id, 'amount' => 300, 'sort_order' => 1]);
        ProductRecipeIngredient::create(['product_recipe_id' => $recipe->id, 'preparation_id' => $cream->id,
            'measure_unit_id' => $this->grams->id, 'amount' => 50, 'sort_order' => 2]);

        $this->signInAs(Access::SUPER_ADMIN);
        Filament::setCurrentPanel('admin');
    }

    public function test_a_food_in_a_recipe_stays_and_the_reason_is_told(): void
    {
        // Told in counts: which restaurants' meals they are is not the food manager's to read.
        $this->assertStringContainsString('«'.$this->lentil->name_ar.'» مستعمل بـ وصفتين', (string) $this->lentil->deletionBlocker());
        $this->assertStringNotContainsString('مجدرة', (string) $this->lentil->deletionBlocker());

        Livewire::test(EditFood::class, ['record' => $this->lentil->id])->callAction('delete')
            ->assertNotified('ما فيك تحذفه هلق');
        Livewire::test(EditFoodSourceRecord::class, ['record' => $this->lentils->id, 'parentRecord' => $this->lentil])->callAction('delete')
            ->assertNotified('ما فيك تحذفه هلق');

        $this->assertModelExists($this->lentil);
        $this->assertModelExists($this->lentils);
    }

    public function test_a_foods_source_page_leads_back_to_the_food(): void
    {
        $edit = FoodSourceRecordResource::getUrl('edit', ['food' => $this->lentil->id, 'record' => $this->lentils->id]);

        $this->get($edit)->assertOk()->assertSee('رجوع إلى '.$this->lentil->name_ar)
            ->assertSee(FoodResource::getUrl('edit', ['record' => $this->lentil]));
    }

    public function test_foods_ticked_together_with_one_in_a_recipe_all_stay(): void
    {
        $spare = $this->ingredient('سماق')->food;

        Livewire::test(ListFood::class)->selectTableRecords([$this->lentil->id, $spare->id])
            ->callAction(TestAction::make('delete')->table()->bulk())->assertNotified('لم يُحذف شيء.');
        $this->assertModelExists($this->lentil);
        $this->assertModelExists($spare);

        Livewire::test(ListFood::class)->selectTableRecords([$spare->id])
            ->callAction(TestAction::make('delete')->table()->bulk());
        $this->assertModelMissing($spare);
        $this->assertSame(0, FoodSourceRecord::query()->where('food_id', $spare->id)->count());
    }

    public function test_a_client_with_a_used_preparation_is_deleted_with_its_meals(): void
    {
        $other = Product::create(['brand_id' => Brand::create(['name' => 'غيره'])->id, 'name' => 'فتة']);

        Livewire::test(EditBrand::class, ['record' => $this->brand->id])
            ->mountAction('delete')->assertMountedActionModalSee(['وجبة وحدة بوصفاتها', 'ما في رجعة'])
            ->callMountedAction();

        $this->assertModelMissing($this->brand);
        $this->assertSame([$other->id], Product::query()->pluck('id')->all());
        $this->assertSame(0, Preparation::query()->count() + ProductRecipeIngredient::query()->count());
        $this->assertModelExists($this->lentil);
    }
}
