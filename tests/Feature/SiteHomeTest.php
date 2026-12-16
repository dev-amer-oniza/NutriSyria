<?php

namespace Tests\Feature;

use App\Models\FoodNutrientValue;
use App\Models\User;
use App\Support\Site\ChainPatterns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

class SiteHomeTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    public function test_home_page_renders_the_public_site(): void
    {
        $this->withoutVite()
            ->get('/')
            ->assertOk()
            ->assertSee('اعرف ما في وجبتك', false)
            ->assertSee(config('site.verification.estimated.label'));
    }

    public function test_the_hero_sits_on_the_syrian_table_with_no_example_card(): void
    {
        $this->assertFileExists(public_path('images/site/hero-table.webp'));
        $this->withoutVite()->get('/')->assertOk()
            ->assertSee(asset('images/site/hero-table.webp'), false)
            ->assertDontSee('مثال توضيحي')                     // the example card is gone (the owner's request)
            ->assertDontSee('لمن تريد أن تراها؟');
    }

    public function test_the_identity_tiles_are_addressed_from_the_sites_root(): void
    {
        $page = $this->withoutVite()->get('/')->assertOk();

        foreach (['pattern', 'pattern-green', 'cover-1', 'cover-2', 'cover-3', 'cover-4'] as $tiles) {
            $this->assertFileExists(public_path("images/site/tiles/$tiles.webp"));
            $page->assertSee("--tiles-$tiles: url('".asset("images/site/tiles/$tiles.webp")."')", false);
        }
    }

    public function test_site_links_are_routes_in_web_php(): void
    {
        $this->withoutVite()
            ->get(route('site.meals'))
            ->assertOk()
            ->assertSee('الوجبات');

        $this->withoutVite()
            ->get('/')
            ->assertDontSee('href="#"', false);
    }

    public function test_chain_patterns_parse_colour_shape_and_distance(): void
    {
        $tiles = ChainPatterns::get('step-1')['tiles'];
        $this->assertSame([['class' => 'ns-tile ns-tile--terracotta ns-tile--q-bl', 'd' => null]], $tiles);

        $hero = ChainPatterns::get('hero');
        $this->assertSame(7, $hero['cols']);
        $this->assertCount(63, $hero['tiles']);
        $this->assertSame(['class' => 'ns-tile ns-tile--empty', 'd' => null], $hero['tiles'][0]);
        $this->assertSame(['class' => 'ns-tile ns-tile--q-bl', 'd' => 3], $hero['tiles'][1]);
    }

    public function test_dish_cover_is_stable_for_the_same_key(): void
    {
        $this->assertSame(ChainPatterns::dishCover('mujaddara'), ChainPatterns::dishCover('mujaddara'));
        $this->assertMatchesRegularExpression('/^dish-[1-4]$/', ChainPatterns::dishCover(42));
    }

    public function test_the_phone_menu_carries_the_guest_buttons_and_the_account_icon_the_rest(): void
    {
        $this->get('/')->assertOk()->assertSeeInOrder(['ns-drawer__account', 'تسجيل الدخول', 'أنشئ حسابك']);

        // Signed in, everything about the person is in the account icon, on every width.
        $this->actingAs(User::factory()->create(['name' => 'سارة']));
        $this->get('/')->assertOk()
            ->assertDontSee('ns-drawer__account')
            ->assertSeeInOrder(['حسابي: سارة', 'يومي', 'احتياجي اليومي', 'أخصائيّي', 'تسجيل الخروج']);
    }

    public function test_the_homepage_reads_in_its_new_order(): void
    {
        $this->withoutVite()->get('/')->assertOk()->assertSeeInOrder([
            'id="services-title"', 'شو فيك تعمل عنا؟',
            'id="road-title"', 'كيف بتشتغل؟',
            'id="who-title"', 'مين إنت؟', 'اختار، ونعرض لك الخدمات.',
            'أرقام بتعرف من وين جاية',
            'id="faq-title"', 'عندك سؤال؟',
            'id="final-title"',
        ], false);
    }

    public function test_the_audiences_are_tabs_with_one_panel_each(): void
    {
        $page = $this->withoutVite()->get('/')->assertOk()
            ->assertSee('role="tablist"', false)
            ->assertSee('اعرف شو بيناسبك')
            ->assertDontSee('اعرف شو بيناسبك إنت');

        foreach (['people', 'restaurants', 'experts'] as $key) {
            $page->assertSee('id="who-tab-'.$key.'"', false)
                ->assertSee('aria-controls="who-panel-'.$key.'"', false)
                ->assertSee('id="who-panel-'.$key.'"', false);
        }

        // Only the first tab is selected before Alpine starts.
        $this->assertSame(1, substr_count($page->getContent(), 'aria-selected="true"'));
    }

    public function test_the_photos_are_light_and_load_when_needed(): void
    {
        $page = $this->withoutVite()->get('/')->assertOk();

        foreach (['for-people', 'for-restaurants', 'for-nutritionists', 'trust-scale'] as $photo) {
            foreach ([640, 1200] as $width) {
                $file = public_path("images/site/photos/$photo-$width.webp");
                $this->assertFileExists($file);
                $this->assertLessThan(150 * 1024, filesize($file), "$photo-$width is too heavy");
            }
            $page->assertSee(asset("images/site/photos/$photo-640.webp").' 640w', false);
        }

        // Every scene photo waits until it is near the screen.
        $this->assertSame(4, substr_count($page->getContent(), 'class="ns-scene__photo"'));
        $this->assertSame(0, preg_match('/<figure class="ns-scene__photo">\s*<img(?![^>]*loading="lazy")/', $page->getContent()));
    }

    public function test_the_search_field_types_its_hints(): void
    {
        $this->withoutVite()->get('/')->assertOk()
            ->assertSee('data-typing="'.e(json_encode(['اكتب اسم الوجبة…', 'اكتب اسم مطعم…', 'اكتب اسم براند…'], JSON_UNESCAPED_UNICODE)).'"', false);

        $this->withoutVite()->get(route('site.brands'))->assertOk()->assertSee('data-typing=', false);
    }

    public function test_the_numbers_strip_waits_for_approved_foods(): void
    {
        $this->withoutVite()->get('/')->assertOk()->assertDontSee('ns-tally', false);

        $this->setUpMeals();
        foreach (['energy_kcal', 'protein_g'] as $code) {
            FoodNutrientValue::create([
                'food_source_record_id' => $this->lentils->id, 'nutrient_id' => $this->nutrients[$code]->id,
                'amount_per_100g' => 10, 'unit' => $this->nutrients[$code]->unit,
            ]);
        }

        $this->withoutVite()->get('/')->assertOk()
            ->assertSee('ns-tally', false)
            ->assertSeeInOrder(['<span data-count>1</span>', 'غذاء معتمد بمصدره', '<span data-count>2</span>', 'قيمة غذائية مراجَعة'], false)
            ->assertDontSee('أكلة من المطبخ السوري');   // no kitchen dishes yet, so no "0"
    }

    public function test_the_questions_answer_from_the_settings(): void
    {
        $this->withoutVite()->get('/')->assertOk()
            ->assertSee('id="faq-title"', false)
            ->assertSee((string) config('site.calculator.free_trials'))
            ->assertSee(route('site.contact'), false);
    }
}
