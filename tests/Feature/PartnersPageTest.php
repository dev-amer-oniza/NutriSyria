<?php

namespace Tests\Feature;

use App\Models\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/** "For restaurants" (the owner's decisions 1a 2a 3b) and its sign-up link. */
class PartnersPageTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
    }

    public function test_the_page_explains_how_to_join_and_keeps_recipes_private(): void
    {
        $this->get(route('site.partners'))->assertOk()
            ->assertSee('قيم غذائية موثّقة لوجباتك، معتمدة بعد المراجعة')
            ->assertSee('href="'.route('site.register').'"', false)
            ->assertSee('لنفعّله كمطعم أو براند')
            ->assertSeeInOrder(['أنشئ حسابك', 'أضف وصفاتك', 'نراجعها ونعتمدها', 'تظهر وجباتك'])
            // Who may read a recipe, said exactly: a linked nutritionist is one of them.
            ->assertSee('الكميات لا تظهر على الموقع أبداً. يراها فقط من يعتمد وصفاتك (مراجع الوصفات، أو أخصائي التغذية المربوط بمطعمك) وإدارة المنصة.')
            ->assertSee('هل تظهر وصفتي للناس؟')
            // The swiped row is named, and the script lets the keyboard into it on a phone.
            ->assertSee('aria-labelledby="benefits-title" data-swipe-row', false)
            ->assertDontSee('مجاني')                    // no price until the owner decides (3b)
            ->assertDontSee('قريباً');
    }

    public function test_the_hero_shows_the_owners_photo_and_a_plain_link_to_a_real_page(): void
    {
        $this->approvedMeal('مجدرة');

        $this->get(route('site.partners'))->assertOk()
            ->assertSee('images/site/photos/partners-chef-640.webp', false)
            ->assertDontSee('partners-figure.svg', false)                // the old drawing is gone
            ->assertSee('class="ns-see-link" href="'.route('site.brands.show', $this->brand->fresh()->slug ?? $this->brand->id).'"', false)
            ->assertSeeInOrder(['شو بتاخد معنا؟', 'كيف بتنضم؟', 'شو بدنا منك؟', 'عندك سؤال؟', 'جاهز تعرض وجباتك بأرقامها؟']);
    }

    public function test_live_numbers_show_only_from_five_restaurants(): void
    {
        $this->approvedMeal('مجدرة');

        $this->get(route('site.partners'))->assertDontSee('وجبة بقيم معتمدة')
            ->assertSee(route('site.brands.show', $this->brand->fresh()->slug ?? $this->brand->id), false); // a real restaurant page to look at

        foreach (range(1, 4) as $i) {
            Brand::create(['name' => "مطعم {$i}"]);
        }

        $this->get(route('site.partners'))->assertSee('مطعماً')->assertSee('وجبة بقيم معتمدة');
    }
}
