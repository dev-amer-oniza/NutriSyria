<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Clusters\Brands\Resources\Products\Pages\CreateProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ListProducts;
use App\Models\Brand;
use App\Models\Product;
use App\Support\SyrianPounds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/** A product's price in new Syrian pounds (the owner's decisions 1a 2a 3a 4b). */
class ProductPriceTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
    }

    private function signInAsOwner(): void
    {
        $this->signInAs(Access::BRAND_OWNER)->brands()->attach($this->brand);
    }

    public function test_the_owner_writes_the_price_of_what_they_sell(): void
    {
        $this->signInAsOwner();
        $meal = $this->approvedMeal('كرالا');

        Livewire::test(EditProduct::class, ['record' => $meal->id])
            ->assertSee('سعر الصحن')
            ->set('data.recipe.serving_unit', 'box')
            ->assertSee('سعر العلبة')
            ->set('data.price', '١٬٢٥٠')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(1250, $meal->fresh()->price);

        Livewire::test(EditProduct::class, ['record' => $meal->id])
            ->assertSet('data.price', '1250', strict: true)
            ->set('data.price', '')
            ->call('save')->assertHasNoFormErrors();
        $this->assertNull($meal->fresh()->price);
    }

    /** The owner's report: a price written in the list, then the product's page would not save. */
    public function test_a_product_with_a_price_saves_when_something_else_is_edited(): void
    {
        $this->signInAsOwner();
        $meal = $this->approvedMeal('كرالا');
        Livewire::test(ListProducts::class)->call('updateTableColumnState', 'price', (string) $meal->id, '350');

        $page = Livewire::test(EditProduct::class, ['record' => $meal->id]);
        $page->call('save')->assertHasNoErrors();
        $page->set('data.description', 'مع كريمة تمر')->call('save')->assertHasNoErrors();

        $this->assertSame([350, 'مع كريمة تمر'], [$meal->fresh()->price, $meal->fresh()->description]);
        $this->assertSame(NutritionApprovalStatus::Approved, NutritionApprovalStatus::of(NutritionApprovalStatus::withApprovalData(Product::query())->findOrFail($meal->id)));
    }

    public function test_a_new_product_takes_a_price_or_none(): void
    {
        $this->signInAsOwner();
        foreach (['كرالا' => '350', 'بلا سعر' => null] as $name => $price) {
            Livewire::test(CreateProduct::class)
                ->set('data.name', $name)->set('data.price', $price)
                ->call('create')->assertHasNoFormErrors();
        }

        $this->assertSame(['كرالا' => 350, 'بلا سعر' => null], Product::orderBy('id')->pluck('price', 'name')->all());
    }

    /** @return array<string, array{string}> */
    public static function wrongPrices(): array
    {
        return ['zero' => ['0'], 'a fraction' => ['12.5'], 'below zero' => ['-350'], 'words' => ['غالي'], 'too high' => [(string) (SyrianPounds::MAX + 1)]];
    }

    #[DataProvider('wrongPrices')]
    public function test_a_wrong_price_is_refused_in_the_form_and_in_the_list(string $price): void
    {
        $this->signInAsOwner();
        $meal = $this->approvedMeal('كرالا', ['price' => 350]);

        Livewire::test(EditProduct::class, ['record' => $meal->id])
            ->set('data.price', $price)->call('save')->assertHasErrors('data.price');
        Livewire::test(ListProducts::class)
            ->call('updateTableColumnState', 'price', (string) $meal->id, $price)
            ->assertReturned(350)
            ->assertNotified('ما انحفظ سعر «كرالا»');

        $this->assertSame(350, $meal->fresh()->price);
    }

    public function test_prices_are_updated_right_in_the_list(): void
    {
        $this->signInAsOwner();
        $meal = $this->approvedMeal('كرالا', ['price' => 350]);

        $list = Livewire::test(ListProducts::class);
        $list->call('updateTableColumnState', 'price', (string) $meal->id, '٤٠٠')->assertReturned(400);
        $this->assertSame(400, $meal->fresh()->price);
        $this->get(route('site.meals.show', $meal))->assertSee('400', false);

        $list->call('updateTableColumnState', 'price', (string) $meal->id, '');
        $this->assertNull($meal->fresh()->price);
    }

    public function test_no_one_writes_another_restaurants_price(): void
    {
        $other = Brand::create(['name' => 'غيره']);
        $theirs = Product::create(['brand_id' => $other->id, 'name' => 'شاورما', 'price' => 500]);
        $this->signInAsOwner();

        Livewire::test(ListProducts::class)->call('updateTableColumnState', 'price', (string) $theirs->id, '1');

        $this->assertSame(500, $theirs->fresh()->price);
    }

    public function test_whoever_only_reads_the_products_does_not_change_a_price(): void
    {
        $meal = $this->approvedMeal('كرالا', ['price' => 1250]);
        $this->signInAs($this->readerOfAllProducts());

        $list = Livewire::test(ListProducts::class)->assertSee('1,250 ل.س');
        $list->call('updateTableColumnState', 'price', (string) $meal->id, '1');

        $this->assertSame(1250, $meal->fresh()->price);
    }

    public function test_the_site_shows_the_price_where_the_meal_is(): void
    {
        $meal = $this->approvedMeal('كرالا', ['price' => 1250]);
        $meal->recipe->update(['serving_unit' => 'box']);
        $this->travelTo('2026-10-02');
        Product::create(['brand_id' => $this->brand->id, 'name' => 'قيد المراجعة', 'price' => 777]);

        $price = '<b class="ns-num">1,250</b> ل.س';
        // The price alone, never "للعلبة" after it (the owner's request).
        $this->get(route('site.meals.show', $meal))->assertOk()->assertSee($price.'</span>', false)->assertDontSee('للعلبة');
        // On the card it has its own line, with the word next to it.
        $this->get(route('site.meals', ['from' => 'restaurant']))
            ->assertSee('<p class="ns-dish__price"><span>السعر</span>', false)->assertSee($price, false);
        $this->get(route('site.brands.show', $this->brand->id))->assertSee($price, false)->assertSee('777');

        $this->signInAs();
        $this->get(route('site.food'))->assertSee($price, false);
        $this->get(route('site.food.meal', $meal))->assertSee($price.'</span>', false)->assertDontSee('للعلبة');
    }

    public function test_a_meal_without_a_price_says_nothing_about_it(): void
    {
        $meal = $this->approvedMeal('كرالا');

        foreach ([route('site.meals.show', $meal), route('site.meals', ['from' => 'restaurant']), route('site.brands.show', $this->brand->id)] as $page) {
            $this->get($page)->assertOk()->assertSee('كرالا')->assertDontSee('ns-price', false)->assertDontSee('ns-dish__price', false)->assertDontSee('ل.س');
        }
    }

    public function test_the_syrian_kitchens_dishes_have_no_price(): void
    {
        $kitchen = Brand::platform();
        $dish = $this->approvedMeal('مجدرة', ['brand_id' => $kitchen->id, 'price' => 350]);

        $this->get(route('site.meals.show', $dish))->assertOk()->assertDontSee('ns-price', false);
    }
}
