<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Models\Brand;
use App\Models\NutritionistProfile;
use App\Models\Product;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Site\MealCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConsultationFixtures;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * Who a meal's page names as having approved its values (the owner's decisions 3a 13a): the
 * nutritionist, by name and with a link to their page while it is listed; nobody when the
 * reviewer approved it.
 */
class MealApproverTest extends TestCase
{
    use ConsultationFixtures, MealFixtures, RefreshDatabase;

    private const REVIEWED = 'قيمها معتمدة بعد المراجعة.';

    private NutritionistProfile $rand;

    private Product $meal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        $this->rand = $this->nutritionist('rand@example.com');
        $this->rand->update(['display_name' => 'رند خليل']);
        $this->meal = $this->approvedMeal('مجدرة');
        $this->link($this->rand->user);
        $this->approvedBy($this->rand->user);
    }

    private function link(?User $nutritionist): void
    {
        app(BrandNutritionist::class)->assign($this->brand->fresh(), $nutritionist?->id);
    }

    /** As RecipeAnalysisService::approve leaves it, with the recipe untouched since. */
    private function approvedBy(?User $user, ?Product $meal = null): void
    {
        $recipe = ($meal ?? $this->meal)->recipe()->firstOrFail();
        $recipe->timestamps = false;
        $recipe->forceFill(['nutrition_approved_by' => $user?->id])->save();
    }

    private function page(?Product $meal = null): TestResponse
    {
        return $this->get(route('site.meals.show', ($meal ?? $this->meal)->id))->assertOk();
    }

    /** The sentence about the approver, as read: tags out, spaces joined. */
    private function sentence(?Product $meal = null): string
    {
        $html = (string) $this->page($meal)->getContent();
        $this->assertSame(1, preg_match('~<div class="ns-meal__verify">(.*?)</div>~su', $html, $found));

        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($found[1])));
    }

    public function test_the_page_names_the_nutritionist_and_links_to_their_page(): void
    {
        $this->assertSame('محسوب محسوبة من مكوّنات موثّقة المصدر وفق كمياتها في الوصفة. '
            .'راجعها واعتمدها: رند خليل، من أخصائيي التغذية، ويعمل مع بيت المجدرة.', $this->sentence());
        $this->page()
            ->assertSee('<a class="ns-link" href="'.route('site.nutritionists.show', $this->rand).'">رند خليل</a>', false)
            ->assertDontSee(self::REVIEWED);
    }

    public function test_a_page_that_is_not_listed_is_not_linked(): void
    {
        $this->page();
        $this->rand->update(['accepting_clients' => false]);

        $this->page()->assertSee('<b>رند خليل</b>', false)->assertDontSee(route('site.nutritionists.show', $this->rand));

        // With no profile at all, the account's own name.
        $this->rand->user->update(['name' => 'رند']);
        $this->rand->delete();
        $this->page()->assertSee('<b>رند</b>', false)->assertSee('ويعمل مع بيت المجدرة');
    }

    public function test_the_name_outlives_the_link_until_someone_else_approves(): void
    {
        $this->page()->assertSee('ويعمل مع بيت المجدرة');

        $this->link(null);
        $this->assertStringEndsWith('راجعها واعتمدها: رند خليل، من أخصائيي التغذية.', $this->sentence());

        $nour = $this->nutritionist('nour@example.com');
        $nour->update(['display_name' => 'نور حداد']);
        $this->link($nour->user);
        // Linked now, but this approval is still the first one's.
        $this->assertStringEndsWith('راجعها واعتمدها: رند خليل، من أخصائيي التغذية.', $this->sentence());

        $this->approvedBy($nour->user);
        $this->assertStringEndsWith('راجعها واعتمدها: نور حداد، من أخصائيي التغذية، ويعمل مع بيت المجدرة.', $this->sentence());
        $this->page()->assertDontSee('رند خليل');
    }

    public function test_nobody_is_named_when_the_reviewer_approved_it(): void
    {
        $reviewer = User::forceCreate(['name' => 'سامر المراجع', 'email' => 'samer@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $reviewer->assignRole(Access::REVIEWER);

        foreach ([$reviewer, null] as $by) {
            $this->approvedBy($by);
            $this->assertSame('محسوب محسوبة من مكوّنات موثّقة المصدر وفق كمياتها في الوصفة. '.self::REVIEWED, $this->sentence());
            $this->page()->assertDontSee('سامر المراجع')->assertDontSee('راجعها واعتمدها');
        }
    }

    public function test_an_account_that_stops_changes_role_or_goes(): void
    {
        $user = $this->rand->user;
        $this->page()->assertSee('رند خليل');

        // Stopped: they did approve it, but approve for nobody now and have no public page.
        $user->forceFill(['is_active' => false])->save();
        $this->assertStringEndsWith('راجعها واعتمدها: رند خليل، من أخصائيي التغذية.', $this->sentence());
        $this->page()->assertDontSee(route('site.nutritionists.show', $this->rand));

        // No longer a nutritionist: «من أخصائيي التغذية» would not be true.
        $user->forceFill(['is_active' => true])->save();
        $user->syncRoles([Access::REVIEWER]);
        $this->assertStringEndsWith(self::REVIEWED, $this->sentence());

        $user->syncRoles([Access::NUTRITIONIST]);
        $this->page()->assertSee('رند خليل');
        $user->delete();
        $this->assertStringEndsWith(self::REVIEWED, $this->sentence());
    }

    public function test_an_estimated_meal_names_them_too_and_a_kitchen_dish_names_nobody(): void
    {
        $proxy = $this->approvedMeal('لبنة', ingredient: $this->ingredient('لبنة', notes: 'مقاربة: زبادي يوناني | FDC: 2'));
        $this->approvedBy($this->rand->user, $proxy);
        $this->assertStringStartsWith('تقديري', $this->sentence($proxy));
        $this->assertStringContainsString('راجعها واعتمدها: رند خليل', $this->sentence($proxy));

        $dish = $this->approvedMeal('فتة', ['brand_id' => Brand::platform()->id]);
        $this->approvedBy($this->rand->user, $dish);
        $this->assertSame('محسوب محسوبة من مكوّنات موثّقة المصدر وفق كمياتها في الوصفة.', $this->sentence($dish));
    }

    /** The name is read when the page opens, so nothing needs clearing: a few rows, on that page only. */
    public function test_the_lists_do_not_read_who_approved_and_the_page_reads_five_rows(): void
    {
        $this->get(route('site.meals', ['from' => 'restaurant']))->assertOk()->assertSee('مجدرة')->assertDontSee('رند خليل');
        $this->assertSame($this->rand->user_id, app(MealCatalog::class)->find($this->meal->id)?->approvedBy);

        $this->page(); // the permissions are kept after this
        DB::enableQueryLog();
        $this->page();
        // The account, its role, its profile, its own permissions, and the clients it works with.
        $this->assertCount(5, DB::getQueryLog());
    }
}
