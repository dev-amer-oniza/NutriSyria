<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Clusters\Brands\Resources\Preparations\Pages\EditPreparation;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Models\FoodNutrientValue;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductRecipeIngredient;
use App\Services\Site\MealCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * The owner's rule: only a change to the recipe (its foods, amounts, weight or servings) takes an
 * approved meal off the site until it is approved again; any other edit leaves it there.
 */
class ApprovalAfterEditTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    private Product $meal;

    private Preparation $cream;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        $oil = $this->ingredient('زيت', allergens: []);
        foreach ([$this->lentils, $oil] as $record) {
            foreach (['energy_kcal' => 116, 'protein_g' => 9, 'fat_g' => 0.4, 'carbohydrate_g' => 20] as $code => $amount) {
                FoodNutrientValue::create(['food_source_record_id' => $record->id, 'nutrient_id' => $this->nutrients[$code]->id,
                    'amount_per_100g' => $amount, 'unit' => $this->nutrients[$code]->unit]);
            }
        }
        $this->cream = Preparation::create(['brand_id' => $this->brand->id, 'name' => 'كريمة تمر', 'weight_after_g' => 400]);
        foreach ([$this->lentils, $oil] as $i => $record) {
            PreparationIngredient::create(['preparation_id' => $this->cream->id, 'food_source_record_id' => $record->id,
                'measure_unit_id' => $this->grams->id, 'amount' => 200, 'sort_order' => $i]);
        }

        $this->meal = $this->approvedMeal('كرالا', ingredient: [$this->lentils, $oil]);
        $line = new ProductRecipeIngredient(['product_recipe_id' => $this->meal->recipe->id, 'preparation_id' => $this->cream->id,
            'measure_unit_id' => $this->grams->id, 'amount' => 50, 'sort_order' => 3]);
        $line->save();
        // As older recipes were kept: the rows' order never written.
        DB::table('product_recipe_ingredients')->update(['updated_at' => '2026-09-30', 'sort_order' => 0]);
        DB::table('product_recipes')->update(['updated_at' => '2026-09-30', 'nutrition_approved_at' => '2026-10-01']);

        $owner = $this->signInAs(Access::BRAND_OWNER);
        $owner->brands()->attach($this->brand);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function otherEdits(): array
    {
        return [
            'nothing, just saved' => [[]],
            'its name' => [['name' => 'كرالا بالتمر']],
            'its words' => [['description' => 'حلو ومشبع']],
            'its section' => [['category_id' => 'new']],
            'its price' => [['price' => '1250']],
            'eaten with bread' => [['eaten_with_bread' => true]],
            'what it is sold as' => [['recipe.serving_unit' => 'box']],
        ];
    }

    #[DataProvider('otherEdits')]
    public function test_any_other_edit_leaves_the_meal_on_the_site(array $data): void
    {
        if (isset($data['category_id'])) {
            $section = (new ProductCategory)->forceFill(['brand_id' => $this->brand->id, 'name' => 'حلو', 'sort_order' => 1]);
            $section->save();
            $data['category_id'] = $section->id;
        }
        $page = Livewire::test(EditProduct::class, ['record' => $this->meal->id]);
        foreach ($data as $field => $value) {
            $page->set("data.{$field}", $value);
        }
        $page->call('save')->assertHasNoFormErrors();

        $this->assertApproved(true);
    }

    public function test_another_order_of_the_rows_leaves_the_meal_on_the_site(): void
    {
        $page = Livewire::test(EditProduct::class, ['record' => $this->meal->id]);
        $rows = $page->get('data.recipe.ingredients');
        $page->set('data.recipe.ingredients', array_reverse($rows, true))->call('save')->assertHasNoFormErrors();

        $this->assertSame([50.0, 300.0, 300.0], $this->meal->recipe->ingredients()->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertApproved(true);
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function preparationEdits(): array
    {
        return [
            'nothing, just saved' => [[], true],
            'its name' => [['name' => 'كريمة التمر'], true],
            'its note' => [['note' => 'تنحفظ بالبراد'], true],
            'its weight' => [['weight_after_g' => 350], false],
        ];
    }

    #[DataProvider('preparationEdits')]
    public function test_a_preparation_sends_its_meals_back_only_when_its_own_recipe_changes(array $data, bool $stays): void
    {
        $page = Livewire::test(EditPreparation::class, ['record' => $this->cream->id]);
        foreach ($data as $field => $value) {
            $page->set("data.{$field}", $value);
        }
        // Asked first when the meal leaves the menu (PreparationReviewsTest).
        $page->call('save');
        $stays ? $page->assertActionNotMounted()->assertHasNoFormErrors() : $page->assertActionMounted('confirmChange')->callMountedAction();

        $this->assertApproved($stays);
    }

    /** @return array<string, array{\Closure}> */
    public static function recipeEdits(): array
    {
        return [
            'another ingredient' => [fn (array $recipe) => [...$recipe, 'ingredients' => [...$recipe['ingredients'], 'new' => [...reset($recipe['ingredients']), 'amount' => 20]]]],
            'the last ingredient taken out' => [fn (array $recipe) => [...$recipe, 'ingredients' => array_slice($recipe['ingredients'], 0, -1, true)]],
            'an amount' => [fn (array $recipe) => [...$recipe, 'ingredients' => self::first($recipe['ingredients'], fn ($row) => [...$row, 'amount' => 250])]],
            'the first ingredient taken out' => [fn (array $recipe) => [...$recipe, 'ingredients' => array_slice($recipe['ingredients'], 1, null, true)]],
            'the servings' => [fn (array $recipe) => [...$recipe, 'servings' => 3]],
            'the weight' => [fn (array $recipe) => [...$recipe, 'weight_after_cooking_g' => 450]],
        ];
    }

    #[DataProvider('recipeEdits')]
    public function test_a_change_to_the_recipe_takes_the_meal_off_until_approved_again(\Closure $change): void
    {
        $page = Livewire::test(EditProduct::class, ['record' => $this->meal->id]);
        $page->set('data.recipe', $change($page->get('data.recipe')))->call('save')->assertHasNoFormErrors();

        $this->assertApproved(false);
    }

    public function test_a_food_taken_out_of_a_preparation_sends_its_meals_back(): void
    {
        $page = Livewire::test(EditPreparation::class, ['record' => $this->cream->id]);
        $page->set('data.ingredients', array_slice($page->get('data.ingredients'), 1, null, true))
            ->call('save')->assertActionMounted('confirmChange')->callMountedAction();

        $this->assertApproved(false);
    }

    public function test_a_renamed_preparation_is_renamed_in_where_the_numbers_come_from(): void
    {
        DB::table('product_recipes')->update(['contributions' => json_encode(['fat_g' => [
            ['label' => 'كريمة تمر', 'amount' => 12, 'after' => false], ['label' => 'زيت', 'amount' => 4, 'after' => false],
        ]])]);

        $this->cream->fresh()->update(['name' => 'كريمة التمر']);

        $this->assertSame(['كريمة التمر', 'زيت'], array_column($this->meal->recipe()->first()->contributions['fat_g'], 'label'));
        $this->assertApproved(true);
    }

    private static function first(array $rows, \Closure $change): array
    {
        $key = array_key_first($rows);

        return [...$rows, $key => $change($rows[$key])];
    }

    private function assertApproved(bool $approved): void
    {
        $product = NutritionApprovalStatus::withApprovalData(Product::query())->findOrFail($this->meal->id);
        $this->assertSame($approved ? NutritionApprovalStatus::Approved : NutritionApprovalStatus::Changed, NutritionApprovalStatus::of($product));
        $this->app->forgetInstance(MealCatalog::class);
        $this->assertSame($approved, app(MealCatalog::class)->find($this->meal->id) !== null);
    }
}
