<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Site\ChainPatterns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteHomeTest extends TestCase
{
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
}
