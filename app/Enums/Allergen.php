<?php

namespace App\Enums;

/** Allergies a person can declare, and what a meal is said to hold (products.allergens). A meal with one never suits them. */
enum Allergen: string
{
    case Gluten = 'gluten';
    case Lactose = 'lactose';
    case Sesame = 'sesame';
    case TreeNuts = 'tree_nuts';
    case Peanuts = 'peanuts';
    case Eggs = 'eggs';
    case Fish = 'fish';
    case Soy = 'soy';
    case Strawberry = 'strawberry';

    public function label(): string
    {
        return match ($this) {
            self::Gluten => 'الغلوتين',
            self::Lactose => 'اللاكتوز',
            self::Sesame => 'السمسم',
            self::TreeNuts => 'المكسرات',
            self::Peanuts => 'الفول السوداني',
            self::Eggs => 'البيض',
            self::Fish => 'السمك',
            self::Soy => 'الصويا',
            self::Strawberry => 'الفريز',
        };
    }

    /** Where it hides in everyday food, so the person recognises it (the set-up's allergy step). */
    public function examples(): string
    {
        return match ($this) {
            self::Gluten => 'قمح، خبز، برغل، فريكة',
            self::Lactose => 'حليب، لبن، جبنة',
            self::Sesame => 'طحينة، سمسم على الخبز',
            self::TreeNuts => 'جوز، لوز، فستق حلبي',
            self::Peanuts => 'فستق عبيد',
            self::Eggs => 'بيض وأكل فيه بيض',
            self::Fish => 'سمك وتونة',
            self::Soy => 'زيت أو صلصة صويا',
            self::Strawberry => 'فريز، مربى أو عصير فريز',
        };
    }
}
