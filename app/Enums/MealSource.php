<?php

namespace App\Enums;

/**
 * Where a logged meal came from (meal_logs.source). The Syrian kitchen is no longer logged
 * (the owner's decision); its case reads what was logged before. A meal scan will add its own.
 */
enum MealSource: string
{
    case Restaurant = 'restaurant';
    case Brand = 'brand';
    case Kitchen = 'kitchen';

    public function label(): string
    {
        return match ($this) {
            self::Restaurant => BrandKind::Restaurant->getLabel(),
            self::Brand => BrandKind::Brand->getLabel(),
            self::Kitchen => 'المطبخ السوري',
        };
    }
}
