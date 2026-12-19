<?php

namespace App\Services\Calculator\MealScan;

use App\Services\Import\ArabicNormalizer;

/**
 * The model's plate, checked against our pantry and turned into calculator lines (pure: no
 * database). The model is never trusted on its own: a line counts only with a key from the
 * pantry (or a name that is exactly one of our foods), its grams are kept within sense (a line
 * past the limits is marked to check, not refused), and the unit is ours: a count of pieces
 * when it said one and we know the piece's weight, a household measure when it lands close,
 * grams otherwise. Anything not in the pantry comes back by name, for "اطلب إضافته".
 */
class ScanMatcher
{
    /** Units a count of pieces goes in ("بيضتين", "رغيف"). */
    public const COUNT_UNITS = ['حبة', 'شريحة', 'فص', 'رغيف', 'ورقة'];

    private const MASS = ['غرام' => 1.0, 'كيلوغرام' => 1000.0];

    /** How close a household measure must land on the grams to be shown instead of them. */
    private const HOUSEHOLD_TOLERANCE = 0.15;

    /**
     * @param  array<string, mixed>  $answer  the model's JSON (dish, size, lines[key, name, grams, count, after])
     * @param  array<string, array<string, mixed>>  $pantry  ScanPantry::all()
     * @param  array<string, mixed>  $limits  config('site.calculator.scan')
     * @return array{dish: string, size: string, lines: list<array<string, mixed>>, missing: list<string>, notes: list<string>}
     */
    public static function match(array $answer, array $pantry, array $limits): array
    {
        $byName = [];
        foreach ($pantry as $key => $item) {
            $byName[ArabicNormalizer::normalize($item['name'])][] = $key;
        }

        $lines = [];
        $missing = [];
        foreach (array_slice((array) ($answer['lines'] ?? []), 0, (int) $limits['max_lines']) as $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $name = trim((string) ($raw['name'] ?? ''));
            $key = (string) ($raw['key'] ?? '');
            if (! isset($pantry[$key])) {
                // A name instead of a key: ours only when it is exactly one of our foods.
                $found = $byName[ArabicNormalizer::normalize($name)] ?? [];
                $key = count($found) === 1 ? $found[0] : '';
            }
            if ($key === '') {
                if ($name !== '' && ! in_array($name, $missing, true)) {
                    $missing[] = mb_substr($name, 0, 60);
                }

                continue;
            }

            $line = self::line($pantry[$key], (float) ($raw['grams'] ?? 0), (float) ($raw['count'] ?? 0), (bool) ($raw['after'] ?? false), $limits);
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        $notes = [];
        $total = array_sum(array_column($lines, 'grams'));
        if ($total > (float) $limits['plate_max_g']) {
            $notes[] = 'الصحن طلع أكبر من العادي ('.round($total).' غ). تأكد من الكميات.';
        }
        $size = (string) ($answer['size'] ?? 'normal');

        return [
            'dish' => mb_substr(trim((string) ($answer['dish'] ?? '')), 0, 80),
            'size' => isset($limits['sizes'][$size]) ? $size : 'normal',
            'lines' => $lines,
            'missing' => $missing,
            'notes' => $notes,
        ];
    }

    /** One ingredient in our unit, or null when there is no amount to go on. */
    private static function line(array $item, float $grams, float $count, bool $after, array $limits): ?array
    {
        $units = $item['units'];
        $gramUnit = self::mass($units, 'غرام');

        // A count of pieces in the piece's weight we hold (an egg is our egg, not the model's).
        if ($count > 0) {
            foreach ($units as $unit) {
                $perPiece = self::perUnit($unit);
                if (in_array($unit['name'], self::COUNT_UNITS, true) && $perPiece !== null) {
                    $amount = max(0.5, round($count * 2) / 2);
                    $grams = $amount * $perPiece;

                    return self::finish($item, $unit, $amount, $grams, $after, $limits);
                }
            }
        }
        if ($grams <= 0) {
            return null;
        }

        // A household measure when it lands within the tolerance, in halves; else plain grams.
        $best = null;
        foreach ($units as $unit) {
            $per = self::perUnit($unit);
            if ($per === null || isset(self::MASS[$unit['name']])) {
                continue;
            }
            $amount = round($grams / $per * 2) / 2;
            if ($amount < 0.5 || $amount > 10) {
                continue;
            }
            $off = abs($amount * $per - $grams) / $grams;
            if ($off <= self::HOUSEHOLD_TOLERANCE && ($best === null || $off < $best[2])) {
                $best = [$unit, $amount, $off];
            }
        }
        if ($best !== null) {
            return self::finish($item, $best[0], $best[1], $best[1] * self::perUnit($best[0]), $after, $limits);
        }
        if ($gramUnit === null) {
            return null;
        }

        return self::finish($item, $gramUnit, max(1.0, round($grams)), max(1.0, round($grams)), $after, $limits);
    }

    private static function finish(array $item, array $unit, float $amount, float $grams, bool $after, array $limits): array
    {
        $fatRich = $item['fat'] >= (float) $limits['fat_rich_g'];
        $check = $grams > (float) $limits['line_max_g']
            || (float) $limits['line_max_kcal'] < $item['kcal'] * $grams / 100
            || ($fatRich && $grams > (float) $limits['fat_max_g']);

        return [
            'record_id' => $item['id'],
            'unit_id' => $unit['id'],
            'amount' => $amount,
            'portion_id' => self::perUnitChoice($unit),
            'after' => $after,
            'grams' => round($grams, 1),
            'fat' => $fatRich,
            'check' => $check,
        ];
    }

    /** Grams in one of this unit: its fixed weight, or its default size's. */
    private static function perUnit(array $unit): ?float
    {
        if ($unit['grams'] !== null) {
            return (float) $unit['grams'];
        }
        foreach ($unit['choices'] as $choice) {
            if ($choice['id'] === $unit['default']) {
                return (float) $choice['grams'];
            }
        }

        return null;
    }

    /** The size picked for a unit that has sizes (its default), so the calculator's line is complete. */
    private static function perUnitChoice(array $unit): ?int
    {
        return $unit['choices'] !== [] ? $unit['default'] : null;
    }

    private static function mass(array $units, string $name): ?array
    {
        foreach ($units as $unit) {
            if ($unit['name'] === $name) {
                return $unit;
            }
        }

        return null;
    }
}
