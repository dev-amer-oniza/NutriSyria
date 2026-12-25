<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Auth\AccountRules;
use App\Enums\ConsultationStatus;
use App\Enums\CriterionSource;
use App\Exceptions\ConsultationRefused;
use App\Filament\Clusters\AccessControl\Resources\Users\Pages\EditUser;
use App\Filament\Clusters\Consultations\Resources\ConsultationRequests\ConsultationRequestResource;
use App\Filament\Clusters\Consultations\Resources\ConsultationRequests\Pages\ListConsultationRequests;
use App\Models\ConsultationRequest;
use App\Models\NutritionistProfile;
use App\Models\User;
use App\Models\UserCriterion;
use App\Notifications\SiteNotification;
use App\Services\Consultations\ClientWorkspace;
use App\Services\Consultations\ConsultationService;
use App\Services\Nutrition\Criteria\PersonalCriteria;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\ConsultationFixtures;
use Tests\TestCase;

class ConsultationTest extends TestCase
{
    use ConsultationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
    }

    private function send(User $client, NutritionistProfile $profile, array $input = []): TestResponse
    {
        return $this->actingAs($client)->post(route('site.consultations.create', $profile), $input + [
            'reason' => 'عندي سكري من النوع الثاني وأريد خطة تناسب أكلنا.',
            'whatsapp' => '0912 345 678',
            'consent' => '1',
        ]);
    }

    public function test_a_person_sends_a_request_and_the_nutritionist_is_told(): void
    {
        $profile = $this->nutritionist();
        $client = $this->client();

        $this->actingAs($client)->get(route('site.nutritionists.show', $profile))
            ->assertOk()->assertSee('اطلب استشارة');
        $this->get(route('site.consultations.create', $profile))->assertOk()
            ->assertSee('لماذا تريد الاستشارة؟')
            ->assertSee('بياناتي وحساسياتي وسجل أكلي ووزني');

        $this->send($client, $profile)->assertRedirect(route('site.my-nutritionist'));

        $request = ConsultationRequest::sole();
        $this->assertSame(ConsultationStatus::Pending, $request->status);
        $this->assertSame($profile->user_id, (int) $request->nutritionist_id);
        $this->assertNotNull($request->consented_at);
        $this->assertTrue($request->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));
        $this->assertSame('+963912345678', $client->fresh()->phone, 'the number is kept for next time');

        // The panel bell only: no email (the owner's decision).
        Notification::assertSentTo($profile->user, DatabaseNotification::class);
        Notification::assertSentTimes(DatabaseNotification::class, 1);
        Notification::assertNothingSentTo($client);

        $this->get(route('site.my-nutritionist'))->assertOk()->assertSee('بانتظار الرد')->assertSee('إلغاء الطلب');
        $this->get(route('site.nutritionists.show', $profile))->assertSee('طلبك بانتظار الرد');
    }

    public function test_the_form_needs_a_reason_a_number_and_consent(): void
    {
        $profile = $this->nutritionist();
        $client = $this->client();
        User::forceCreate(['name' => 'x', 'email' => 'x@example.com', 'password' => 'x-secret-1', 'phone' => '+963955555555']);

        $this->send($client, $profile, ['reason' => 'قصير', 'whatsapp' => '', 'consent' => ''])
            ->assertSessionHasErrors(['reason', 'whatsapp', 'consent']);
        $this->send($client, $profile, ['whatsapp' => '0955 555 555'])->assertSessionHasErrors(['whatsapp']);
        $this->send($client, $profile, ['website' => 'http://spam.example'])->assertSessionHasErrors(['website']);
        $this->send($client, $profile, ['reason' => str_repeat('أ', 501)])->assertSessionHasErrors(['reason']);

        $this->assertSame(0, ConsultationRequest::count());
    }

    public function test_a_guest_signs_in_first_and_a_person_without_basics_completes_them(): void
    {
        $profile = $this->nutritionist();

        $this->get(route('site.nutritionists.show', $profile))->assertSee('اطلب استشارة');
        $this->get(route('site.consultations.create', $profile))->assertRedirect(route('site.login'));

        $this->actingAs($this->client(withProfile: false))
            ->get(route('site.consultations.create', $profile))
            ->assertRedirect(route('site.onboarding.show', 'body'))
            ->assertSessionHas('error');
    }

    public function test_one_nutritionist_at_a_time_and_not_oneself(): void
    {
        $reem = $this->nutritionist();
        $omar = $this->nutritionist('omar@example.com');
        $client = $this->client();

        $this->send($client, $reem);
        $this->send($client, $omar)->assertRedirect(route('site.my-nutritionist'))->assertSessionHas('error');
        $this->get(route('site.nutritionists.show', $omar))->assertSee('لديك أخصائي أو طلب حالياً');
        $this->assertSame(1, ConsultationRequest::count());

        // A nutritionist may book a colleague, never themself.
        $omar->user->profile()->create(['sex' => 'male', 'birth_year' => 1985, 'height_cm' => 175, 'weight_kg' => 80, 'daily_life' => 'seated', 'work_days' => 7, 'goal' => 'maintain']);
        $this->send($omar->user, $omar, ['whatsapp' => $omar->user->phone])->assertRedirect(route('site.nutritionists.show', $omar))->assertSessionHas('error');
        $this->actingAs($omar->user)->get(route('site.nutritionists.show', $omar))->assertSee('هذه صفحتك');
    }

    public function test_a_hidden_nutritionist_cannot_be_booked(): void
    {
        $profile = $this->nutritionist();
        $profile->forceFill(['accepting_clients' => false])->save();

        $this->send($this->client(), $profile)->assertNotFound();
        $this->assertSame(0, ConsultationRequest::count());
    }

    public function test_a_person_cancels_their_own_request_only(): void
    {
        $profile = $this->nutritionist();
        $client = $this->client();
        $request = $this->pending($client, $profile);

        $this->actingAs($this->client('other@example.com'))
            ->post(route('site.consultations.cancel', $request->id))->assertNotFound();

        $this->actingAs($client)->post(route('site.consultations.cancel', $request->id))
            ->assertRedirect(route('site.my-nutritionist'));
        $this->assertSame(ConsultationStatus::Cancelled, $request->fresh()->status);

        // Free to ask someone else now.
        $this->send($client, $this->nutritionist('omar@example.com'))->assertSessionHasNoErrors();
        $this->assertSame(2, ConsultationRequest::count());
    }

    public function test_an_unanswered_request_expires_after_seven_days(): void
    {
        $profile = $this->nutritionist();
        $client = $this->client();
        $request = $this->pending($client, $profile);

        $this->travel(7)->days();
        $this->travel(1)->minutes();

        $this->actingAs($client)->get(route('site.my-nutritionist'))->assertOk()->assertSee('انتهت مدته');
        $this->assertSame(ConsultationStatus::Expired, $request->fresh()->status);
        $this->expectException(ConsultationRefused::class);
        app(ConsultationService::class)->accept($profile->user, $request);
    }

    public function test_the_nutritionist_accepts_from_the_panel_and_sees_the_number_after(): void
    {
        $profile = $this->nutritionist();
        $client = $this->client();
        $request = $this->pending($client, $profile);
        $someoneElses = $this->pending($this->client('lina@example.com'), $this->nutritionist('omar@example.com'), '+963944444444');

        $this->actingAs($profile->user);
        Filament::setCurrentPanel('admin');

        $this->assertSame('1', ConsultationRequestResource::getNavigationBadge());
        Livewire::test(ListConsultationRequests::class)
            ->assertCanSeeTableRecords([$request])
            ->assertCanNotSeeTableRecords([$someoneElses])
            ->assertSee('34 سنة')
            ->assertDontSee('+963912345678')
            ->callAction(TestAction::make('accept')->table($request))
            ->assertNotified('قُبل الطلب. تواصل معه على واتساب.');

        $this->assertSame(ConsultationStatus::Accepted, $request->fresh()->status);
        Notification::assertSentTo($client, SiteNotification::class, fn ($n) => str_contains($n->title, 'قبل') && $n->via($client) === ['database']);

        Livewire::test(ListConsultationRequests::class)->assertSee('+963912345678');
        $this->assertNull(ConsultationRequestResource::getNavigationBadge());
    }

    public function test_declining_needs_no_reason_but_passes_one_on(): void
    {
        $profile = $this->nutritionist();
        $client = $this->client();
        $request = $this->pending($client, $profile);

        $this->actingAs($profile->user);
        Filament::setCurrentPanel('admin');

        Livewire::test(ListConsultationRequests::class)
            ->callAction(TestAction::make('decline')->table($request), ['reason' => 'جدولي ممتلئ هذا الشهر.']);

        $request->refresh();
        $this->assertSame(ConsultationStatus::Declined, $request->status);
        $this->assertSame('جدولي ممتلئ هذا الشهر.', $request->decline_reason);
        Notification::assertSentTo($client, SiteNotification::class,
            fn ($n) => str_contains($n->title, 'اعتذر') && $n->body === 'جدولي ممتلئ هذا الشهر.');
    }

    public function test_only_the_addressed_nutritionist_answers(): void
    {
        $request = $this->pending($this->client(), $this->nutritionist());
        $omar = $this->nutritionist('omar@example.com')->user;

        $this->assertFalse($omar->can('respond', $request));
        $this->assertFalse($omar->can('view', $request));
        $this->expectException(NotFoundHttpException::class);
        app(ConsultationService::class)->accept($omar, $request);
    }

    public function test_the_admin_does_not_read_consultation_requests(): void
    {
        $this->signInAs(Access::SUPER_ADMIN);

        $this->assertFalse(ConsultationRequestResource::canAccess());
        $this->get(ConsultationRequestResource::getUrl())->assertForbidden();
    }

    public function test_ending_the_link_gives_the_person_their_own_criteria_back(): void
    {
        $profile = $this->nutritionist();
        $client = $this->client();
        $request = $this->pending($client, $profile);
        app(ConsultationService::class)->accept($profile->user, $request);

        $criteria = app(PersonalCriteria::class);
        $criteria->setByNutritionist($client, 'sodium_mg', 1500, $profile->user, 'ضغط مرتفع');
        $this->assertSame(CriterionSource::Nutritionist, $criteria->for($client)->get('sodium_mg')->source);

        $this->actingAs($client)->get(route('site.my-nutritionist'))
            ->assertSee('أخصائيّك الآن')->assertSee('تواصل على واتساب')->assertSee('إنهاء الارتباط');
        $this->get(route('site.criteria'))->assertDontSee('اختر أخصائياً');

        $this->post(route('site.consultations.end', $request->id))->assertRedirect(route('site.my-nutritionist'));

        $request->refresh();
        $this->assertSame(ConsultationStatus::Ended, $request->status);
        $this->assertSame($client->id, (int) $request->ended_by);
        $this->assertSame(CriterionSource::Default, $criteria->for($client)->get('sodium_mg')->source);
        $this->assertSame(0, UserCriterion::where('user_id', $client->id)->where('source', CriterionSource::Nutritionist)->count());
        Notification::assertSentTo($profile->user, DatabaseNotification::class,
            fn (DatabaseNotification $n) => str_contains(json_encode($n->data, JSON_UNESCAPED_UNICODE), 'أنهى'));

        $this->get(route('site.my-nutritionist'))->assertSee('لم تختر أخصائياً بعد')->assertSee('انتهى الارتباط');
    }

    public function test_a_nutritionist_who_leaves_gives_their_clients_their_own_numbers_back(): void
    {
        $reem = $this->nutritionist();
        $omar = $this->nutritionist('omar@example.com');
        [$sara, $lina, $huda] = [$this->client(), $this->client('lina@example.com'), $this->client('huda@example.com')];
        $calculated = app(PersonalCriteria::class)->for($sara)->get('energy_kcal')->value;
        foreach ([[$sara, $reem, '+963911111111'], [$lina, $omar, '+963922222222']] as [$client, $profile, $phone]) {
            app(ClientWorkspace::class)->setCriterion($profile->user, $this->linked($client, $profile, $phone), 'energy_kcal', 2600.0);
        }
        $this->pending($huda, $reem, '+963933333333');

        // The account is deleted, and whoever does it reads what that undoes.
        $this->assertStringContainsString('ارتباطه مع المراجعين (1)', AccountRules::deletionWarning($reem->user));
        $reem->user->delete();
        $energy = app(PersonalCriteria::class)->for(User::findOrFail($sara->id))->get('energy_kcal');
        $this->assertSame([$calculated, CriterionSource::Default], [$energy->value, $energy->source]);
        $this->assertFalse(app(ConsultationService::class)->isManaged($sara));
        Notification::assertSentTo($sara, SiteNotification::class, fn (SiteNotification $n) => $n->title === 'أنهى د. reem@example.com الارتباط');
        Notification::assertSentTo($huda, SiteNotification::class, fn (SiteNotification $n) => $n->title === 'اعتذر د. reem@example.com عن طلبك');
        $this->assertSame(2600.0, app(PersonalCriteria::class)->for(User::findOrFail($lina->id))->get('energy_kcal')->value);

        // Or their role is changed from the users page.
        $this->signInAs(Access::SUPER_ADMIN);
        Livewire::test(EditUser::class, ['record' => $omar->user_id])->fillForm(['role' => Access::REVIEWER])->call('save')->assertHasNoFormErrors();
        $this->assertSame($calculated, app(PersonalCriteria::class)->for(User::findOrFail($lina->id))->get('energy_kcal')->value);
        $this->assertSame(ConsultationStatus::Ended, ConsultationRequest::query()->where('user_id', $lina->id)->sole()->status);
    }

    public function test_values_left_behind_before_that_rule_are_cleared_once(): void
    {
        [$sara, $lina] = [$this->client(), $this->client('lina@example.com')];
        $profile = $this->nutritionist();
        $linked = $this->linked($lina, $profile);
        app(ClientWorkspace::class)->setCriterion($profile->user, $linked, 'energy_kcal', 2600.0);
        // What a deleted account used to leave: the values, with no link behind them.
        app(PersonalCriteria::class)->setByNutritionist($sara, 'energy_kcal', 2600.0, $profile->user);

        (require database_path('migrations/2026_12_29_000000_drop_values_left_by_nutritionists_who_are_gone.php'))->up();

        $this->assertSame([$lina->id], UserCriterion::query()->pluck('user_id')->map(fn ($id) => (int) $id)->all());
    }
}
