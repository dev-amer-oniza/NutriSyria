<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\SubscriptionStatus;
use App\Filament\Clusters\Subscriptions\Pages\PaymentSettingsPage;
use App\Filament\Clusters\Subscriptions\Resources\CalculatorSubscriptions\CalculatorSubscriptionResource;
use App\Models\CalculatorSubscription;
use App\Models\CalculatorTrial;
use App\Models\User;
use App\Services\Calculator\CalculatorSubscriptions;
use App\Services\Calculator\PaymentSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\KitchenRecipeFixtures;
use Tests\TestCase;

/**
 * The calculator subscription (stage 3, the owner's flow and decisions 1b 2a 3a 4a 5a): pay on
 * Sham Cash, upload the receipt, the admin hears (panel bell and ntfy) and activates 30 days.
 */
class CalculatorSubscriptionsTest extends TestCase
{
    use KitchenRecipeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpKitchenRecipe();
        Storage::fake('local');
        Storage::fake('public');
        Http::fake();
        config(['services.ntfy.topic' => 'ns-test-topic', 'services.ntfy.url' => 'https://ntfy.example']);
        app(PaymentSettings::class)->save('payment/qr.webp', 'abc123def456');
    }

    private function person(): User
    {
        return User::forceCreate(['name' => 'سامر', 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function admin(): User
    {
        $admin = User::forceCreate(['name' => 'المدير', 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true]);
        $admin->assignRole(Access::SUPER_ADMIN);

        return $admin;
    }

    private function send(User $user, ?UploadedFile $file = null)
    {
        return $this->actingAs($user)->post(route('site.calculator.subscribe.store'), [
            'receipt' => $file ?? UploadedFile::fake()->image('receipt.jpg', 600, 900),
        ]);
    }

    public function test_the_page_shows_where_to_pay(): void
    {
        $this->actingAs($this->person())->get(route('site.calculator.subscribe'))->assertOk()
            ->assertSee('ادفع بشام كاش')->assertSee('abc123def456')->assertSee('ارفع الإيصال')
            ->assertSee('3$');
    }

    public function test_a_guest_is_asked_to_sign_in(): void
    {
        $this->get(route('site.calculator.subscribe'))->assertRedirect(route('site.login'));
    }

    public function test_without_payment_details_nobody_is_asked_to_pay(): void
    {
        app(PaymentSettings::class)->save(null, null);
        $user = $this->person();

        $this->actingAs($user)->get(route('site.calculator.subscribe'))->assertOk()
            ->assertSee('الدفع جاية قريباً')->assertDontSee('ارفع الإيصال');
        $this->send($user)->assertSessionHas('error');
        $this->assertSame(0, CalculatorSubscription::count());
    }

    public function test_a_receipt_is_kept_privately_and_the_admin_hears_with_no_name_on_the_phone(): void
    {
        $admin = $this->admin();
        $user = $this->person();

        $this->send($user)->assertRedirect(route('site.calculator.subscribe'))->assertSessionHas('status');

        $subscription = CalculatorSubscription::sole();
        $this->assertSame(SubscriptionStatus::Pending, $subscription->status);
        Storage::disk('local')->assertExists($subscription->receipt_path);
        Storage::disk('public')->assertMissing($subscription->receipt_path);
        $this->assertSame(1, $admin->notifications()->count());

        Http::assertSent(fn ($request) => $request->url() === 'https://ntfy.example'
            && $request['topic'] === 'ns-test-topic'
            && ! str_contains(json_encode($request->data(), JSON_UNESCAPED_UNICODE), 'سامر'));

        $this->actingAs($user)->get(route('site.calculator.subscribe'))->assertSee('وصلنا إيصالك، وعم نراجعه')->assertDontSee('ارفع الإيصال');
    }

    public function test_one_receipt_waits_at_a_time_and_only_pictures_or_pdf_are_taken(): void
    {
        $user = $this->person();
        $this->send($user, UploadedFile::fake()->create('notes.txt', 10, 'text/plain'))->assertSessionHasErrors('receipt');
        $this->send($user, UploadedFile::fake()->create('receipt.pdf', 200, 'application/pdf'))->assertSessionHasNoErrors();
        $this->send($user)->assertSessionHas('error');

        $this->assertSame(1, CalculatorSubscription::count());
        $this->assertTrue(CalculatorSubscription::sole()->isPdf());
    }

    public function test_activation_gives_thirty_days_and_unlimited_analyses(): void
    {
        $user = $this->person();
        foreach (range(1, 5) as $i) {
            CalculatorTrial::forceCreate(['user_id' => $user->id, 'analyses' => 4]);
        }
        $this->send($user);
        $this->travelTo(now()->addHour());

        $ends = app(CalculatorSubscriptions::class)->activate(CalculatorSubscription::sole(), $this->admin());

        $this->assertTrue($ends->equalTo(now()->addDays(30)));
        $this->assertSame(1, $user->notifications()->where('data->topic', 'subscription')->count());

        $this->postJson(route('site.calculator.analyze'), [
            'lines' => [['record_id' => $this->lentils->id, 'unit_id' => $this->g->id, 'amount' => 100]],
            'servings' => 1,
        ])->assertOk()->assertJsonPath('trials.unlimited', true);
        $this->get(route('site.calculator'))->assertSee('الاشتراك مفعّل')->assertSee('وجباتي');
        $this->get(route('site.calculator.subscribe'))->assertSee('مشترك لحد');

        // The period ends: back to the used-up trials.
        $this->travelTo(now()->addDays(31));
        $this->postJson(route('site.calculator.analyze'), [
            'lines' => [['record_id' => $this->lentils->id, 'unit_id' => $this->g->id, 'amount' => 100]],
            'servings' => 1,
        ])->assertStatus(402);
    }

    public function test_a_renewal_starts_where_the_current_period_ends(): void
    {
        $user = $this->person();
        $service = app(CalculatorSubscriptions::class);
        $this->send($user);
        $first = $service->activate(CalculatorSubscription::sole(), $this->admin());

        $this->travelTo(now()->addDays(20));
        $this->send($user);
        $second = $service->activate(CalculatorSubscription::query()->where('status', SubscriptionStatus::Pending)->sole(), $this->admin());

        $this->assertSame($first->addDays(30)->toDateTimeString(), $second->toDateTimeString());
    }

    public function test_a_rejection_needs_a_reason_and_the_person_reads_it(): void
    {
        $user = $this->person();
        $this->send($user);

        app(CalculatorSubscriptions::class)->reject(CalculatorSubscription::sole(), $this->admin(), 'المبلغ ما وصل لحسابنا');

        $this->assertSame(1, $user->notifications()->count());
        $this->actingAs($user)->get(route('site.calculator.subscribe'))
            ->assertSee('المبلغ ما وصل لحسابنا')->assertSee('ارفع الإيصال');
    }

    public function test_reminders_three_days_before_and_at_the_end_once_each(): void
    {
        $user = $this->person();
        $this->send($user);
        app(CalculatorSubscriptions::class)->activate(CalculatorSubscription::sole(), $this->admin());
        $service = app(CalculatorSubscriptions::class);

        $this->travelTo(now()->addDays(20));
        $service->remindIfDue($user);
        $this->assertSame(1, $user->notifications()->count()); // only the activation

        $this->travelTo(now()->addDays(8));
        $service->remindIfDue($user);
        Cache::flush();
        $service->remindIfDue($user);
        $this->assertSame(2, $user->notifications()->count());

        $this->travelTo(now()->addDays(3));
        Cache::flush();
        $service->remindIfDue($user);
        Cache::flush();
        $service->remindIfDue($user);
        $this->assertSame(3, $user->notifications()->count());
        $this->assertSame('خلص اشتراكك بحاسبة الوجبات', $user->notifications()->latest('created_at')->first()->data['title']);
    }

    public function test_receipts_lose_their_file_a_year_after_the_answer(): void
    {
        $user = $this->person();
        $this->send($user);
        $subscription = CalculatorSubscription::sole();
        app(CalculatorSubscriptions::class)->activate($subscription, $this->admin());
        $path = $subscription->receipt_path;

        $this->travelTo(now()->addDays(300));
        $this->assertSame(0, app(CalculatorSubscriptions::class)->pruneReceipts());

        $this->travelTo(now()->addDays(70));
        $this->assertSame(1, app(CalculatorSubscriptions::class)->pruneReceipts());
        Storage::disk('local')->assertMissing($path);
        $this->assertNull($subscription->fresh()->receipt_path);
    }

    public function test_the_admin_sees_the_receipts_and_opens_one(): void
    {
        $this->send($this->person());
        $subscription = CalculatorSubscription::sole();
        $this->signInAs(Access::SUPER_ADMIN);

        $this->get(CalculatorSubscriptionResource::getUrl())->assertOk()->assertSee('سامر')->assertSee('ينتظر التفعيل');
        $this->get(route('receipts.show', $subscription))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(PaymentSettingsPage::getUrl())->assertOk()->assertSee('صورة الـQR');
    }

    public function test_no_one_else_opens_a_receipt_or_the_list(): void
    {
        $this->send($this->person());
        $subscription = CalculatorSubscription::sole();

        $this->actingAs($this->person())->get(route('receipts.show', $subscription))->assertNotFound();
        $this->signInAs(Access::REVIEWER);
        $this->get(route('receipts.show', $subscription))->assertNotFound();
        $this->get(CalculatorSubscriptionResource::getUrl())->assertForbidden();
    }
}
