<?php

namespace Tests\Unit;

use App\Services\Calculator\MealScan\ScanMatcher;
use PHPUnit\Framework\TestCase;

/** The model's plate checked against our pantry: keys only from it, our units, limits marked. */
class ScanMatcherTest extends TestCase
{
    private const LIMITS = [
        'max_lines' => 15, 'line_max_g' => 500, 'line_max_kcal' => 900, 'fat_max_g' => 60, 'plate_max_g' => 1500,
        'sizes' => ['small' => 0.75, 'normal' => 1.0, 'large' => 1.3], 'fat_rich_g' => 80,
    ];

    private function grams(int $id = 1): array
    {
        return ['id' => $id, 'name' => 'غرام', 'grams' => 1.0, 'choices' => [], 'default' => null];
    }

    private function pantry(): array
    {
        return [
            'r1' => ['id' => 1, 'name' => 'بيض', 'form' => 'نيء', 'kcal' => 143.0, 'fat' => 9.5,
                'units' => [$this->grams(), ['id' => 5, 'name' => 'حبة', 'grams' => 50.0, 'choices' => [], 'default' => null]]],
            'r2' => ['id' => 2, 'name' => 'أرز', 'form' => 'مطبوخ', 'kcal' => 130.0, 'fat' => 0.3,
                'units' => [$this->grams(), ['id' => 6, 'name' => 'كوب', 'grams' => 158.0, 'choices' => [], 'default' => null]]],
            'r3' => ['id' => 3, 'name' => 'زيت زيتون', 'form' => null, 'kcal' => 884.0, 'fat' => 100.0, 'units' => [$this->grams()]],
            'r4' => ['id' => 4, 'name' => 'دجاج', 'form' => 'مطبوخ', 'kcal' => 190.0, 'fat' => 7.0, 'units' => [$this->grams()]],
        ];
    }

    public function test_a_count_of_pieces_takes_our_piece_weight(): void
    {
        $plate = ScanMatcher::match(['dish' => 'بيض مسلوق', 'size' => 'normal', 'lines' => [
            ['key' => 'r1', 'name' => 'بيض', 'grams' => 120, 'count' => 2, 'after' => false],
        ]], $this->pantry(), self::LIMITS);

        $this->assertSame(['record_id' => 1, 'unit_id' => 5, 'amount' => 2.0], array_intersect_key($plate['lines'][0], array_flip(['record_id', 'unit_id', 'amount'])));
        $this->assertSame(100.0, $plate['lines'][0]['grams']); // 2 × our 50 g, not the model's 120
    }

    public function test_a_household_measure_when_it_lands_close_else_grams(): void
    {
        $plate = ScanMatcher::match(['lines' => [
            ['key' => 'r2', 'name' => 'رز', 'grams' => 160, 'after' => false],   // ≈ 1 cup (158 g)
            ['key' => 'r4', 'name' => 'دجاج', 'grams' => 123.4, 'after' => false], // no household unit: grams
        ]], $this->pantry(), self::LIMITS);

        $this->assertSame([6, 1.0], [$plate['lines'][0]['unit_id'], $plate['lines'][0]['amount']]);
        $this->assertSame([1, 123.0], [$plate['lines'][1]['unit_id'], $plate['lines'][1]['amount']]);
    }

    public function test_anything_not_in_the_pantry_comes_back_by_name_and_an_unknown_key_is_never_used(): void
    {
        $plate = ScanMatcher::match(['lines' => [
            ['key' => 'none', 'name' => 'فريكة', 'grams' => 150, 'after' => false],
            ['key' => 'r999', 'name' => 'سماق', 'grams' => 2, 'after' => false],
            ['key' => 'none', 'name' => 'زيت زيتون', 'grams' => 10, 'after' => true], // exactly one of ours: used
        ]], $this->pantry(), self::LIMITS);

        $this->assertSame(['فريكة', 'سماق'], $plate['missing']);
        $this->assertCount(1, $plate['lines']);
        $this->assertSame(3, $plate['lines'][0]['record_id']);
        $this->assertTrue($plate['lines'][0]['after']);
        $this->assertTrue($plate['lines'][0]['fat']); // the oil the oil question scales
    }

    public function test_a_line_past_the_limits_is_kept_and_marked_to_check(): void
    {
        $plate = ScanMatcher::match(['size' => 'giant', 'lines' => [
            ['key' => 'r3', 'name' => 'زيت', 'grams' => 90, 'after' => false],
            ['key' => 'r4', 'name' => 'دجاج', 'grams' => 1450, 'after' => false],
        ]], $this->pantry(), self::LIMITS);

        $this->assertTrue($plate['lines'][0]['check']);
        $this->assertTrue($plate['lines'][1]['check']);
        $this->assertSame('normal', $plate['size']);  // an unknown size falls back
        $this->assertNotEmpty($plate['notes']);        // 1540 g: a bigger plate than usual
    }
}
