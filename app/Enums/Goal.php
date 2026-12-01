<?php

namespace App\Enums;

enum Goal: string
{
    case Lose = 'lose';
    case Maintain = 'maintain';
    case Gain = 'gain';

    public function label(): string
    {
        return match ($this) {
            self::Lose => 'إنقاص الوزن',
            self::Maintain => 'المحافظة على وزني',
            self::Gain => 'زيادة الوزن',
        };
    }

    /** Its picture in the activity step (resources/views/site/partials/activity-icon). */
    public function icon(): string
    {
        return match ($this) {
            self::Lose => 'trending-down',
            self::Maintain => 'scale',
            self::Gain => 'trending-up',
        };
    }

    /** Its card's colour in the activity step. */
    public function tone(): string
    {
        return match ($this) {
            self::Lose => 'sage',
            self::Maintain => 'pine',
            self::Gain => 'terracotta',
        };
    }
}
