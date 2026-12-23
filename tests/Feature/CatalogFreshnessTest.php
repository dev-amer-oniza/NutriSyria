<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Filament\Clusters\Kitchen\Resources\Categories\Pages\ManageKitchenCategories;
use App\Models\Brand;
use App\Models\DataSource;
use App\Models\ProductCategory;
use App\Services\Nutrition\ProductReviewNotes;
use App\Services\Site\MealCatalog;
use App\Services\Site\PublicCatalogCache;
use App\Services\Site\RestaurantDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/** The site's cache after each kind of change: the next visitor sees it, and the disk does not fill. */
class CatalogFreshnessTest extends TestCase
{
    use MealFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMeals();
    }

    public function test_a_review_note_takes_the_meal_off_the_site_and_its_answer_brings_it_back(): void
    {
        $meal = $this->approvedMeal('مجدرة');
        $reviewer = $this->signInAs(Access::REVIEWER);
        $this->assertNotNull(app(MealCatalog::class)->find($meal->id));

        $note = app(ProductReviewNotes::class)->send($meal, $reviewer, 'راجع كمية الزيت');
        $this->assertNull(app(MealCatalog::class)->find($meal->id));

        app(ProductReviewNotes::class)->withdraw($note, $reviewer);
        $this->assertNotNull(app(MealCatalog::class)->find($meal->id));
    }

    public function test_dragging_the_menu_sections_changes_their_order_on_the_site(): void
    {
        $this->signInAs(Access::SUPER_ADMIN);
        $kitchen = Brand::platform();
        $ids = [];
        foreach (['فطور', 'غداء'] as $i => $name) {
            $category = new ProductCategory(['name' => $name]);
            $category->forceFill(['brand_id' => $kitchen->id, 'sort_order' => $i + 1])->save();
            $ids[] = $category->id;
            $this->approvedMeal("أكلة $name", ['brand_id' => $kitchen->id, 'category_id' => $category->id]);
        }
        $order = fn () => array_column(app(RestaurantDirectory::class)->menu($kitchen->id)['sections'], 'name');
        $this->assertSame(['فطور', 'غداء'], $order());

        Livewire::test(ManageKitchenCategories::class)->call('reorderTable', array_reverse($ids));

        $this->assertSame(['غداء', 'فطور'], $order());
    }

    public function test_renaming_a_data_source_shows_on_the_method_page(): void
    {
        $source = DataSource::create(['code' => 'lab', 'name' => 'مخبر قديم', 'type' => 'laboratory']);
        $this->ingredient('برغل', $source->id);
        $this->get(route('site.method'))->assertSee('مخبر قديم');

        $source->update(['name' => 'مخبر دمشق']);

        $this->get(route('site.method'))->assertSee('مخبر دمشق')->assertDontSee('مخبر قديم');
    }

    /** A visitor between the write and its commit rebuilds the old state: the commit must renew it. */
    public function test_a_change_inside_a_transaction_renews_the_site_once_it_is_committed(): void
    {
        $meal = $this->approvedMeal('مجدرة');
        $cache = app(PublicCatalogCache::class);

        DB::transaction(function () use ($meal, $cache) {
            $meal->update(['name' => 'مجدرة برغل']);
            $cache->remember('probe', fn () => 'read before the commit');
        });

        $this->assertSame('read after it', $cache->remember('probe', fn () => 'read after it'));
    }

    public function test_changes_do_not_pile_up_files_on_the_disk(): void
    {
        $dir = storage_path('framework/testing/catalog-cache-'.getmypid());
        config(['cache.default' => 'file', 'cache.stores.file.path' => $dir, 'cache.stores.file.lock_path' => $dir]);
        Cache::forgetDriver('file');
        $files = fn () => count(File::allFiles($dir));

        try {
            $meal = $this->approvedMeal('مجدرة');
            $this->get(route('site.meals'))->assertOk();
            $before = $files();

            foreach (range(1, 5) as $i) {
                $meal->update(['description' => "وصف $i"]);
                $this->get(route('site.meals.show', $meal->id))->assertOk();
                $this->get(route('site.meals'))->assertOk();
            }

            $this->assertLessThanOrEqual($before + 1, $files());
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_an_empty_answer_is_kept_too(): void
    {
        $cache = app(PublicCatalogCache::class);
        $built = 0;
        foreach (range(1, 3) as $i) {
            $this->assertNull($cache->remember('nothing', function () use (&$built) {
                $built++;

                return null;
            }));
        }

        $this->assertSame(1, $built);
    }
}
