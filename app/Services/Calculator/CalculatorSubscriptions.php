<?php

namespace App\Services\Calculator;

use App\Auth\Access;
use App\Data\Calculator\SubscriptionState;
use App\Enums\SubscriptionStatus;
use App\Exceptions\SubscriptionRefused;
use App\Filament\Clusters\Subscriptions\Resources\CalculatorSubscriptions\CalculatorSubscriptionResource;
use App\Models\CalculatorSubscription;
use App\Models\User;
use App\Notifications\SiteNotification;
use App\Services\Notifications\Ntfy;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The meal calculator's subscription (the owner's flow): the person sends the equivalent of
 * config('site.calculator.price') on Sham Cash, uploads the receipt, the admin hears in the panel
 * and on the phone (ntfy), looks at it and activates config('site.calculator.days') days from
 * that moment (2a), or rejects it with a reason. A renewal sent while subscribed starts where the
 * current period ends. Reminders before and at the end (3a); receipts dropped a year after the
 * answer (5a). The receipt lives on the private disk and only the admin opens it.
 */
class CalculatorSubscriptions
{
    private const DISK = 'local';

    public function __construct(
        private readonly PaymentSettings $payment,
        private readonly Ntfy $ntfy,
    ) {}

    /** The end of the person's paid period, or null (one query). */
    public function activeUntil(User $user): ?CarbonImmutable
    {
        $end = CalculatorSubscription::query()->where('user_id', $user->getKey())
            ->where('status', SubscriptionStatus::Active)->where('ends_at', '>', now())->max('ends_at');

        return $end !== null ? CarbonImmutable::parse($end) : null;
    }

    /** For the subscription page: from the person's latest receipts (one query). */
    public function state(User $user): SubscriptionState
    {
        $rows = CalculatorSubscription::query()->where('user_id', $user->getKey())
            ->latest('id')->limit(10)->get(['id', 'status', 'ends_at', 'reject_reason', 'created_at']);

        $until = $rows->filter(fn (CalculatorSubscription $s) => $s->status === SubscriptionStatus::Active && $s->ends_at?->isFuture())
            ->max('ends_at');
        $pending = $rows->first(fn (CalculatorSubscription $s) => $s->isPending());
        $latest = $rows->first();

        return new SubscriptionState(
            activeUntil: $until !== null ? CarbonImmutable::parse($until) : null,
            pendingSince: $pending?->created_at?->toImmutable(),
            rejectedReason: $pending === null && $latest?->status === SubscriptionStatus::Rejected ? $latest->reject_reason : null,
        );
    }

    /**
     * The person's receipt: stored privately, and the admins told.
     *
     * @throws SubscriptionRefused while one already waits, or before the admin set the payment details
     */
    public function submit(User $user, UploadedFile $receipt): CalculatorSubscription
    {
        if (! $this->payment->get()->ready()) {
            throw new SubscriptionRefused('الدفع مو جاهز بعد. جرّب بعد شوي.');
        }

        $subscription = DB::transaction(function () use ($user, $receipt): CalculatorSubscription {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $waiting = CalculatorSubscription::query()->where('user_id', $user->getKey())
                ->where('status', SubscriptionStatus::Pending)->exists();
            if ($waiting) {
                throw new SubscriptionRefused('إيصالك السابق لسا عم نراجعه. منبعتلك إشعار أول ما نفعّلك.');
            }

            $mime = (string) $receipt->getMimeType();
            $path = $receipt->storeAs('receipts', Str::ulid()->toBase32().'.'.$this->extension($mime), self::DISK);

            $subscription = new CalculatorSubscription;
            $subscription->forceFill([
                'user_id' => $user->getKey(),
                'status' => SubscriptionStatus::Pending,
                'receipt_path' => $path,
                'receipt_mime' => $mime,
            ])->save();

            return $subscription;
        });

        $this->tellAdmins($subscription);

        return $subscription;
    }

    /** Active from now (or from the end of the current period) for config('site.calculator.days') days. */
    public function activate(CalculatorSubscription $subscription, User $admin): CarbonInterface
    {
        $this->mustWait($subscription);
        $starts = CarbonImmutable::now();
        $current = $this->activeUntil($subscription->user);
        if ($current !== null && $current->greaterThan($starts)) {
            $starts = $current;
        }
        $ends = $starts->addDays((int) config('site.calculator.days'));

        $subscription->forceFill([
            'status' => SubscriptionStatus::Active,
            'starts_at' => $starts,
            'ends_at' => $ends,
            'reviewed_by' => $admin->getKey(),
            'reviewed_at' => now(),
        ])->save();
        $subscription->user->notify(SiteNotification::subscriptionActivated($ends));

        return $ends;
    }

    public function reject(CalculatorSubscription $subscription, User $admin, string $reason): void
    {
        $this->mustWait($subscription);
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('A rejection needs its reason.');
        }

        $subscription->forceFill([
            'status' => SubscriptionStatus::Rejected,
            'reject_reason' => $reason,
            'reviewed_by' => $admin->getKey(),
            'reviewed_at' => now(),
        ])->save();
        $subscription->user->notify(SiteNotification::subscriptionRejected($reason));
    }

    /**
     * "قرّب يخلص" config('site.calculator.remind_before_days') before the end, and "خلص" after it,
     * each once a period. Checked once a day per person (a cache key, like the weekly weighing),
     * from the site bell, so no scheduler is needed.
     */
    public function remindIfDue(User $user): void
    {
        if (! Cache::add('subscription-check.'.$user->getKey().'.'.now()->toDateString(), true, now()->addDay())) {
            return;
        }

        $latest = CalculatorSubscription::query()->where('user_id', $user->getKey())
            ->where('status', SubscriptionStatus::Active)->orderByDesc('ends_at')->first();
        if ($latest === null || $latest->ends_at === null) {
            return;
        }

        $ends = $latest->ends_at;
        if ($ends->isFuture()) {
            if ($latest->reminded_soon_at === null && $ends->lessThanOrEqualTo(now()->addDays((int) config('site.calculator.remind_before_days')))) {
                $latest->forceFill(['reminded_soon_at' => now()])->save();
                $user->notify(SiteNotification::subscriptionEndingSoon($ends));
            }

            return;
        }

        $renewing = CalculatorSubscription::query()->where('user_id', $user->getKey())
            ->where('status', SubscriptionStatus::Pending)->exists();
        if ($latest->reminded_end_at === null && ! $renewing && $ends->greaterThan(now()->subDays(30))) {
            $latest->forceFill(['reminded_end_at' => now()])->save();
            $user->notify(SiteNotification::subscriptionEnded());
        }
    }

    /** Receipts answered more than config('site.calculator.receipt_keep_days') ago lose their file (5a). */
    public function pruneReceipts(): int
    {
        $old = CalculatorSubscription::query()->whereNotNull('receipt_path')
            ->where('status', '!=', SubscriptionStatus::Pending)
            ->where('reviewed_at', '<', now()->subDays((int) config('site.calculator.receipt_keep_days')))
            ->get(['id', 'receipt_path']);

        foreach ($old as $subscription) {
            Storage::disk(self::DISK)->delete((string) $subscription->receipt_path);
            $subscription->forceFill(['receipt_path' => null])->save();
        }

        return $old->count();
    }

    public function pendingCount(): int
    {
        return CalculatorSubscription::query()->where('status', SubscriptionStatus::Pending)->count();
    }

    public function disk(): string
    {
        return self::DISK;
    }

    private function mustWait(CalculatorSubscription $subscription): void
    {
        if (! $subscription->isPending()) {
            throw new InvalidArgumentException('This receipt was answered already.');
        }
    }

    private function extension(string $mime): string
    {
        return match ($mime) {
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
    }

    /** In the panel's bell with the person's name; on the phone with no name at all (see Ntfy). */
    private function tellAdmins(CalculatorSubscription $subscription): void
    {
        $url = CalculatorSubscriptionResource::getUrl();
        $admins = User::query()->where('is_active', true)->role(Access::SUPER_ADMIN)->get();
        if ($admins->isNotEmpty()) {
            Notification::make()
                ->title('إيصال اشتراك جديد بالحاسبة')
                ->body('من '.$subscription->user->name.'. افتحه وفعّل الاشتراك.')
                ->icon('heroicon-o-banknotes')
                ->warning()
                ->actions([Action::make('open')->label('اشتراكات الحاسبة')->url($url)->markAsRead()])
                ->sendToDatabase($admins);
        }

        $this->ntfy->send('إيصال اشتراك جديد', 'في إيصال اشتراك بالحاسبة عم ينتظر التفعيل.', $url);
    }
}
