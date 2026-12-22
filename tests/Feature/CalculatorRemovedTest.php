<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    public function test_everything_it_kept_is_deleted_and_nothing_else(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('receipts/a.webp', 'x');
        Storage::disk('local')->put('saved-meals/b.webp', 'x');
        Storage::disk('local')->put('imports/keep.csv', 'x');
        Storage::disk('public')->put('payment/qr.webp', 'x');
        Storage::disk('public')->put('brands/logo.webp', 'x');

        (require database_path('migrations/2026_12_12_000000_create_calculator_subscriptions.php'))->up();
        DB::table('site_settings')->insert(['key' => 'payment.account', 'value' => 'x']);

        $user = User::forceCreate(['name' => 'عامر', 'email' => 'a@example.com', 'password' => 'x-secret-1', 'is_active' => true]);
        $notice = fn (string $url) => DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'x', 'notifiable_type' => User::class,
            'notifiable_id' => $user->id, 'data' => json_encode(['format' => 'site', 'url' => $url]), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['/calculator', '/calculator/subscribe', '/admin/subscriptions/calculator-subscriptions', '/account/daily', '/account/criteria'] as $url) {
            $notice($url);
        }

        (require database_path('migrations/2026_12_22_000000_drop_calculator_tables.php'))->up();

        foreach (['calculator_trials', 'saved_meals', 'calculator_subscriptions', 'ingredient_requests', 'site_settings'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        $this->assertSame(['imports/keep.csv'], Storage::disk('local')->allFiles());
        $this->assertSame(['brands/logo.webp'], Storage::disk('public')->allFiles());
        $this->assertEqualsCanonicalizing(['/account/daily', '/account/criteria'],
            DB::table('notifications')->pluck('data')->map(fn ($d) => json_decode($d, true)['url'])->all());
    }
}
