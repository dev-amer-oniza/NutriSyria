<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What one serving is, as the restaurant sells it (the owner's decision 6a): a plate, a box, a
 * cup, a sandwich, a bag, or a piece. A piece is counted ("قطعتين"); the others are shared out
 * ("نص الصحن"). Weights stay in grams: no small or large plate is guessed (7a).
 */
enum ServingUnit: string implements HasLabel
{
    case Plate = 'plate';
    case Box = 'box';
    case Cup = 'cup';
    case Sandwich = 'sandwich';
    case Bag = 'bag';
    case Piece = 'piece';

    /** 3 to 10 in words: "تلات قطع" reads right where a digit would jump sides in Arabic. */
    private const FEW = [3 => 'تلات', 4 => 'أربع', 5 => 'خمس', 6 => 'ست', 7 => 'سبع', 8 => 'تمن', 9 => 'تسع', 10 => 'عشر'];

    /** How many pieces a meal page may suggest at most. */
    public const MAX_PIECES = 6;

    public function getLabel(): string
    {
        return match ($this) {
            self::Plate => 'صحن',
            self::Box => 'علبة',
            self::Cup => 'كاسة',
            self::Sandwich => 'سندويشة',
            self::Bag => 'كيس',
            self::Piece => 'قطعة',
        };
    }

    /** Counted one by one (cookies, a bar) rather than shared out. */
    public function countable(): bool
    {
        return $this === self::Piece;
    }

    /** "الصحن", "العلبة" */
    public function definite(): string
    {
        return 'ال'.$this->getLabel();
    }

    /** "صحن واحد", "علبة واحدة": one serving, for "القيم لـ…". */
    public function one(): string
    {
        return $this->getLabel().' '.($this->feminine() ? 'واحدة' : 'واحد');
    }

    /** "كيس وزنه 100 غ", "علبة وزنها 100 غ" */
    public function weighing(string $weight): string
    {
        return $this->getLabel().' '.($this->feminine() ? 'وزنها' : 'وزنه')." {$weight}";
    }

    /** "صحنين", "علبتين", "قطعتين" */
    public function two(): string
    {
        return match ($this) {
            self::Plate => 'صحنين',
            self::Box => 'علبتين',
            self::Cup => 'كاستين',
            self::Sandwich => 'سندويشتين',
            self::Bag => 'كيسين',
            self::Piece => 'قطعتين',
        };
    }

    /**
     * An amount of servings in words: "ربع الصحن" … "الصحن كامل", "صحن ونص", "صحنين"; for
     * pieces "نص قطعة", "قطعة واحدة", "قطعتين", "تلات قطع".
     */
    public function amount(float $servings): string
    {
        if ($this->countable()) {
            $n = (int) round($servings);

            return match (true) {
                $servings < 1.0 => 'نص قطعة',
                $n === 1 => 'قطعة واحدة',
                $n === 2 => 'قطعتين',
                default => (self::FEW[$n] ?? $n).' قطع',
            };
        }

        return match (true) {
            $servings >= 2.0 => $this->two(),
            $servings >= 1.5 => $this->getLabel().' ونص',
            $servings >= 1.0 => $this->definite().' '.($this->feminine() ? 'كاملة' : 'كامل'),
            $servings >= 0.75 => 'تلت أرباع '.$this->definite(),
            $servings >= 0.5 => 'نص '.$this->definite(),
            default => 'ربع '.$this->definite(),
        };
    }

    /** @return array<string, string> value => label, for the panel */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $unit) => [$unit->value => $unit->getLabel()])->all();
    }

    private function feminine(): bool
    {
        return in_array($this, [self::Box, self::Cup, self::Sandwich, self::Piece], true);
    }
}
