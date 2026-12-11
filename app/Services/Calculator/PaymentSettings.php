<?php

namespace App\Services\Calculator;

use App\Data\Calculator\PaymentDetails;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The payment QR and account ID (the owner's decision 4a: changed from the panel, "طريقة الدفع",
 * if the account changes). Kept in site_settings and cached, so the subscription page reads no
 * table; saving clears the cache.
 */
class PaymentSettings
{
    private const QR = 'payment.qr';

    private const ACCOUNT = 'payment.account';

    private const CACHE = 'site-settings.payment';

    public function get(): PaymentDetails
    {
        $values = Cache::rememberForever(self::CACHE, fn () => DB::table('site_settings')
            ->whereIn('key', [self::QR, self::ACCOUNT])->pluck('value', 'key')->all());

        return new PaymentDetails(
            ($values[self::QR] ?? null) ?: null,
            ($values[self::ACCOUNT] ?? null) ?: null,
        );
    }

    public function save(?string $qrPath, ?string $account): void
    {
        $now = now();
        foreach ([self::QR => $qrPath, self::ACCOUNT => $account] as $key => $value) {
            DB::table('site_settings')->updateOrInsert(['key' => $key], [
                'value' => filled($value) ? trim((string) $value) : null,
                'updated_at' => $now,
            ]);
        }
        Cache::forget(self::CACHE);
    }
}
