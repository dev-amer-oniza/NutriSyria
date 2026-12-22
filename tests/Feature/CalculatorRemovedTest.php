<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The meal calculator, "وجباتي" and the subscription are gone (the owner's decision). */
class CalculatorRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_addresses_lead_to_the_meals(): void
    {
        foreach (['/calculator', '/calculator/subscribe', '/calculator?from=3'] as $old) {
            $this->get($old)->assertRedirect(route('site.meals'));
        }
        $this->get('/syrian-kitchen/7/my-recipe')->assertRedirect(route('site.meals.show', 7));
        $this->post('/calculator')->assertStatus(405);
        $this->get('/account/meals')->assertNotFound();
    }

    public function test_no_page_offers_it_any_more(): void
    {
        $user = User::forceCreate(['name' => 'عامر', 'email' => 'a@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);

        foreach ([$this->get('/'), $this->actingAs($user)->get('/'), $this->get(route('site.daily'))] as $page) {
            $page->assertOk()->assertDontSee('الحاسبة')->assertDontSee('حاسبة الوجبات')->assertDontSee('حاسبتي')->assertDontSee('وجباتي')->assertDontSee('/calculator', false);
        }
    }

    public function test_its_tables_go_only_while_they_hold_nothing(): void
    {
        foreach (['calculator_trials', 'saved_meals', 'calculator_subscriptions', 'ingredient_requests', 'site_settings'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }

        // A server where someone kept a payment account: that table stays, the empty one goes.
        (require database_path('migrations/2026_12_12_000000_create_calculator_subscriptions.php'))->up();
        DB::table('site_settings')->insert(['key' => 'payment', 'value' => 'x']);
        (require database_path('migrations/2026_12_22_000000_drop_calculator_tables.php'))->up();

        $this->assertTrue(Schema::hasTable('site_settings'));
        $this->assertFalse(Schema::hasTable('calculator_subscriptions'));
    }
}
