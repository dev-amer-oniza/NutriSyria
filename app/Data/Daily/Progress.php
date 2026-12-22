<?php

namespace App\Data\Daily;

use App\Models\WeightLog;
use Carbon\CarbonImmutable;

/** One week of "تقدّمي" (ProgressView): its seven days against their needs, the mean, and the weighings. */
final readonly class Progress
{
    /** The mean comes from this many recorded days (the owner's decision 2a). */
    public const MEAN_DAYS = 3;

    /**
     * @param  list<array{date: CarbonImmutable, eaten: array<string, float>|null, needs: array<string, float>|null, waiting: int, today: bool, future: bool}>  $days  Saturday to Friday; eaten is null for a day with nothing recorded
     * @param  list<WeightLog>  $weights  newest first
     */
    public function __construct(
        public array $days,
        public array $weights,
        public bool $thisWeek,
        public ?CarbonImmutable $previousWeek,
        public ?CarbonImmutable $nextWeek,
        /** Some day shown is from before the needs were kept. */
        public bool $guessed,
    ) {}

    /**
     * The days the mean is of: recorded, whole (not today), and with nothing uncounted.
     *
     * @return list<array{date: CarbonImmutable, eaten: array<string, float>, needs: array<string, float>|null, waiting: int, today: bool, future: bool}>
     */
    public function meanDays(): array
    {
        return array_values(array_filter($this->days, fn (array $d) => $d['eaten'] !== null && ! $d['today'] && $d['waiting'] === 0));
    }

    /**
     * @return array<string, array{eaten: float, need: float|null}>|null by DayLog::VALUES; null with too few days
     */
    public function mean(): ?array
    {
        $days = $this->meanDays();
        if (count($days) < self::MEAN_DAYS) {
            return null;
        }

        $mean = [];
        foreach (DayLog::VALUES as $value) {
            $mean[$value] = [
                'eaten' => round(array_sum(array_map(fn (array $d) => $d['eaten'][$value], $days)) / count($days)),
                'need' => $days[0]['needs'] === null ? null : round(array_sum(array_map(fn (array $d) => $d['needs'][$value] ?? 0, $days)) / count($days)),
            ];
        }

        return $mean;
    }

    /** Days recorded so far, today too. */
    public function recorded(): int
    {
        return count(array_filter($this->days, fn (array $d) => $d['eaten'] !== null));
    }

    /** Someone new: the first week, and not enough of it yet to say anything. */
    public function starting(): bool
    {
        return $this->thisWeek && $this->previousWeek === null && $this->mean() === null;
    }
}
