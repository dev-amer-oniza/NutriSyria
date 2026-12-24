<?php

namespace App\Rules;

use App\Support\SyrianPounds;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A product's price as typed in the panel: whole new pounds, more than nothing (SyrianPounds). */
class SyrianPrice implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $price = SyrianPounds::read($value);

        if ($price === false) {
            $fail('اكتب السعر رقم صحيح بلا كسور، مثلاً 350.');
        } elseif ($price === 0) {
            $fail('السعر لازم يكون أكبر من صفر. إذا ما بدك تعرض سعر، اترك الخانة فاضية.');
        } elseif ($price > SyrianPounds::MAX) {
            $fail('السعر كبير كتير (الحد '.SyrianPounds::text(SyrianPounds::MAX).'). تأكد إنه بالليرة الجديدة.');
        }
    }
}
