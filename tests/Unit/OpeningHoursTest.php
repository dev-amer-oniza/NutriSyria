<?php

namespace Tests\Unit;

use App\Support\Site\OpeningHours;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class OpeningHoursTest extends TestCase
{
    /** 2026-12-05 is a Saturday. */
    private function at(string $time, string $date = '2026-12-05'): Carbon
    {
        return Carbon::parse($date.' '.$time);
    }

    public function test_it_needs_days_and_both_times(): void
    {
        $this->assertNull(OpeningHours::from(null, '10:00', '18:00'));
        $this->assertNull(OpeningHours::from([6], null, '18:00'));
        $this->assertNull(OpeningHours::from([6], '10:00', 'later'));
        $this->assertNotNull(OpeningHours::from(['6'], '10:00:00', '18:00:00'));
    }

    public function test_open_between_the_times_on_its_days_only(): void
    {
        $hours = OpeningHours::from([6, 0, 1, 2, 3, 4], '10:00', '18:00');

        $this->assertFalse($hours->isOpen($this->at('09:59')));
        $this->assertTrue($hours->isOpen($this->at('10:00')));
        $this->assertTrue($hours->isOpen($this->at('17:59')));
        $this->assertFalse($hours->isOpen($this->at('18:00')));
        $this->assertFalse($hours->isOpen($this->at('12:00', '2026-12-04')));   // Friday off
    }

    public function test_hours_past_midnight_belong_to_the_day_they_started(): void
    {
        $hours = OpeningHours::from([4], '18:00', '02:00');   // Thursday night only

        $this->assertTrue($hours->isOpen($this->at('23:00', '2026-12-03')));
        $this->assertTrue($hours->isOpen($this->at('01:30', '2026-12-04')));   // Friday small hours
        $this->assertFalse($hours->isOpen($this->at('02:00', '2026-12-04')));
        $this->assertFalse($hours->isOpen($this->at('19:00', '2026-12-04')));  // Friday evening
    }

    public function test_the_same_time_twice_means_all_day(): void
    {
        $hours = OpeningHours::from([6], '00:00', '00:00');

        $this->assertTrue($hours->isOpen($this->at('03:00')));
        $this->assertSame('24 ساعة', $hours->timeText());
    }

    public function test_it_says_when_it_opens_next(): void
    {
        $hours = OpeningHours::from([6, 0, 1, 2, 3, 4], '10:00', '18:30');

        $this->assertSame('بيفتح الساعة 10 صباحاً', $hours->nextOpening($this->at('08:00')));
        $this->assertSame('بيفتح بكرا 10 صباحاً', $hours->nextOpening($this->at('19:00')));
        $this->assertSame('بيفتح السبت 10 صباحاً', $hours->nextOpening($this->at('19:00', '2026-12-03')));
        $this->assertNull($hours->nextOpening($this->at('12:00')));
    }

    public function test_days_and_times_in_words(): void
    {
        $this->assertSame('كل يوم', OpeningHours::from(range(0, 6), '10:00', '18:00')->dayText());
        $this->assertSame('من السبت للخميس', OpeningHours::from([6, 0, 1, 2, 3, 4], '10:00', '18:00')->dayText());
        $this->assertSame('السبت، الاثنين', OpeningHours::from([1, 6], '10:00', '18:00')->dayText());
        $this->assertSame('10 صباحاً – 6:30 مساءً', OpeningHours::from([6], '10:00', '18:30')->timeText());
        $this->assertSame('12 ظهراً – 12 بالليل', OpeningHours::from([6], '12:00', '00:00')->timeText());
    }
}
