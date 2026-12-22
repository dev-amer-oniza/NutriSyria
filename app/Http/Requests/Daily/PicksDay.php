<?php

namespace App\Http\Requests\Daily;

use App\Services\Daily\LogDay;
use Carbon\CarbonImmutable;
use Closure;

/** An optional `day` field: which of the open days (LogDay) it is for; none = today. */
trait PicksDay
{
    /** @return array<string, list<mixed>> */
    protected function dayRules(): array
    {
        return ['day' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
            if (LogDay::parse($value) === null) {
                $fail('فيك تسجّل لليوم أو لآخر '.config('site.daily.log_back_days').' أيام بس.');
            }
        }]];
    }

    public function day(): CarbonImmutable
    {
        return LogDay::parse($this->validated('day')) ?? LogDay::open()[0];
    }
}
