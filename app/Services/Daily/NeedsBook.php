<?php

namespace App\Services\Daily;

use App\Data\Daily\DayLog;
use App\Data\Daily\KeptNeeds;
use App\Data\Nutrition\CriteriaSheet;
use App\Models\User;
use App\Services\Nutrition\Fit\MealFitService;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what a person needs a day (the owner's decision 1a): written when they open "متابعتي" and it
 * differs from the last kept, so past days stay measured against the needs of their time.
 */
class NeedsBook
{
    private const DECIMALS = 4;

    public function __construct(private readonly MealFitService $fits) {}

    /**
     * The person's own visit: one query, and one write on a day the needs changed.
     *
     * @param  CriteriaSheet|null  $sheet  their sheet, when the page has already worked it out
     */
    public function open(User $user, ?CriteriaSheet $sheet = null): KeptNeeds
    {
        $rows = $this->rows($user);
        $today = DailyLog::now()->toDateString();
        $now = $this->current($sheet ?? $this->fits->sheetFor($user));

        if ($now !== null && $now !== end($rows)) {
            DB::table('daily_needs')->upsert(
                [['user_id' => $user->getKey(), 'since' => $today, ...$now]], ['user_id', 'since'], DayLog::VALUES);
            $rows[$today] = $now;
        }

        return new KeptNeeds($today, $now, $rows);
    }

    /**
     * @return array<string, array<string, float>> 'Y-m-d' => needs, oldest first
     */
    public function rows(User $user): array
    {
        return DB::table('daily_needs')->where('user_id', $user->getKey())->orderBy('since')->get()
            ->mapWithKeys(fn (object $row) => [substr($row->since, 0, 10) => array_map(
                fn (string $value) => round((float) $row->{$value}, self::DECIMALS),
                array_combine(DayLog::VALUES, DayLog::VALUES),
            )])->all();
    }

    /** @return array<string, float>|null the four daily needs of a criteria sheet */
    private function current(?CriteriaSheet $sheet): ?array
    {
        if (! $sheet) {
            return null;
        }

        $needs = [];
        foreach (DayLog::VALUES as $value) {
            $needs[$value] = round((float) ($sheet->get($value)->value ?? 0), self::DECIMALS);
        }

        return $needs;
    }
}
