<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\FoodSourceStatus;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ListProducts;
use App\Filament\Clusters\Consultations\Resources\Clients\Pages\ListClients;
use App\Filament\Clusters\Kitchen\Resources\Dishes\Pages\ListKitchenDishes;
use App\Models\Brand;
use App\Models\Food;
use App\Models\FoodPortion;
use App\Models\FoodSourceRecord;
use App\Models\ImportBatch;
use App\Models\MeasureUnit;
use App\Models\Product;
use App\Services\Import\BatchReview;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\ConsultationFixtures;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * Lists that once read the database again for every row (N+1): the number of queries must not
 * grow with the rows. preventLazyLoading does not see loadMissing() or a query written by hand.
 */
class QueryCountTest extends TestCase
{
    use ConsultationFixtures, MealFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMeals();
    }

    private function queries(Closure $run): int
    {
        // The notices of recipes the test just saved go out first: they are not this page's.
        $this->app->terminate();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_the_nutritionists_page(): void
    {
        $open = fn () => $this->get(route('site.nutritionists'))->assertOk();
        foreach (range(1, 2) as $i) {
            $this->nutritionist("n$i@example.com");
        }
        $open();
        $few = $this->queries($open);
        foreach (range(3, 9) as $i) {
            $this->nutritionist("n$i@example.com");
        }

        $this->assertSame($few, $this->queries($open));
    }

    public function test_a_nutritionists_clients(): void
    {
        $profile = $this->nutritionist();
        $link = fn (int $i) => $this->linked($this->client("c$i@example.com"), $profile, "+96391234560$i");
        $link(1);
        $link(2);
        $this->actingAs($profile->user);
        $open = fn () => Livewire::test(ListClients::class)->assertOk();
        $open();
        $few = $this->queries($open);
        foreach (range(3, 8) as $i) {
            $link($i);
        }

        $this->assertSame($few, $this->queries($open));
    }

    public function test_an_owners_products_with_their_prices(): void
    {
        $this->signInAs(Access::BRAND_OWNER)->brands()->attach($this->brand);
        $add = fn (int $i) => $this->approvedMeal("وجبة $i", ['price' => 100 + $i]);
        $add(1);
        $add(2);
        $open = fn () => Livewire::test(ListProducts::class)->assertOk();
        $open();
        $few = $this->queries($open);
        foreach (range(3, 9) as $i) {
            $add($i);
        }

        $this->assertSame($few, $this->queries($open));
    }

    /** Each row opens the page its reader may use, asked of what the list already counted. */
    public function test_every_restaurants_products_for_whoever_reads_them_all(): void
    {
        $this->signInAs($this->readerOfAllProducts());
        $add = fn (int $i) => $this->approvedMeal("وجبة $i");
        $add(1);
        $add(2);
        $open = fn () => Livewire::test(ListProducts::class)->assertOk();
        $open();
        $few = $this->queries($open);
        foreach (range(3, 9) as $i) {
            $add($i);
        }

        $this->assertSame($few, $this->queries($open));
    }

    public function test_the_kitchens_dishes(): void
    {
        $this->signInAs(Access::SUPER_ADMIN);
        $kitchen = Brand::platform()->id;
        $add = fn (int $i) => Product::create(['brand_id' => $kitchen, 'name' => "أكلة $i"]);
        $add(1);
        $add(2);
        $open = fn () => Livewire::test(ListKitchenDishes::class)->assertOk();
        $open();
        $few = $this->queries($open);
        foreach (range(3, 9) as $i) {
            $add($i);
        }

        $this->assertSame($few, $this->queries($open));
    }

    /** The batch page's "portions to decide": it took ten queries a record. */
    public function test_the_portions_to_decide_of_a_batch(): void
    {
        $batch = (new ImportBatch)->forceFill(['status' => 'committed', 'original_filename' => 'x', 'file_path' => 'x', 'file_sha256' => str_repeat('0', 64)]);
        $batch->save();
        $piece = MeasureUnit::create(['code' => 'piece', 'name_ar' => 'حبة', 'dimension' => 'count']);
        $add = function (int $i) use ($batch, $piece) {
            $food = Food::create(['name_ar' => "غذاء $i"]);
            $record = FoodSourceRecord::create(['food_id' => $food->id, 'data_source_id' => $this->lentils->data_source_id,
                'external_ref' => "r$i", 'status' => FoodSourceStatus::PendingReview]);
            $record->forceFill(['import_batch_id' => $batch->id])->save();
            foreach ([80, 120] as $grams) {
                FoodPortion::create(['food_id' => $food->id, 'food_source_record_id' => $record->id, 'measure_unit_id' => $piece->id,
                    'amount' => 1, 'gram_weight' => $grams, 'description' => "size $grams"]);
            }
        };
        $add(1);
        $add(2);
        $read = fn () => (new BatchReview)->ambiguousPortions($batch);
        $few = $this->queries($read);
        foreach (range(3, 9) as $i) {
            $add($i);
        }

        $this->assertSame($few, $this->queries($read));
        $this->assertCount(9, $read());
    }
}
