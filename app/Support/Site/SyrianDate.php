<?php

namespace App\Support\Site;

use Carbon\CarbonInterface;

/** Dates in the words people use in Syria: "الأربعاء 25 تشرين التاني". */
final class SyrianDate
{
    private const DAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

    private const SHORT_DAYS = ['أحد', 'اثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت'];

    private const MONTHS = [1 => 'كانون التاني', 'شباط', 'آذار', 'نيسان', 'أيار', 'حزيران', 'تموز', 'آب', 'أيلول', 'تشرين الأول', 'تشرين التاني', 'كانون الأول'];

    public static function long(CarbonInterface $date): string
    {
        return self::DAYS[$date->dayOfWeek].' '.$date->day.' '.self::MONTHS[$date->month];
    }

    /** "اليوم", "مبارح", else the day itself. $today is the reader's own. */
    public static function near(CarbonInterface $date, CarbonInterface $today): string
    {
        return match (true) {
            $date->isSameDay($today) => 'اليوم',
            $date->isSameDay($today->copy()->subDay()) => 'مبارح',
            default => self::long($date),
        };
    }

    /** "21 – 27 تشرين التاني", or "29 تشرين التاني – 5 كانون الأول" across two months. */
    public static function range(CarbonInterface $from, CarbonInterface $to): string
    {
        return $from->month === $to->month
            ? $from->day.' – '.$to->day.' '.self::MONTHS[$to->month]
            : $from->day.' '.self::MONTHS[$from->month].' – '.$to->day.' '.self::MONTHS[$to->month];
    }

    /** "3 كانون الأول 2026" */
    public static function date(CarbonInterface $date): string
    {
        return $date->day.' '.self::MONTHS[$date->month].' '.$date->year;
    }

    /** "22 كانون الأول", with its year once it is another one. */
    public static function day(CarbonInterface $date): string
    {
        return $date->year === now()->year ? $date->day.' '.self::MONTHS[$date->month] : self::date($date);
    }

    public static function shortDay(CarbonInterface $date): string
    {
        return self::SHORT_DAYS[$date->dayOfWeek];
    }
}
