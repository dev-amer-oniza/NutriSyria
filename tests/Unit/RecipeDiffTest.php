<?php

namespace Tests\Unit;

use App\Services\Nutrition\RecipeDiff;
use App\Services\Nutrition\RecipeSnapshots;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What changed in a recipe, in the words the approver and the restaurant read. */
class RecipeDiffTest extends TestCase
{
    /** 400 g of oats, 30 g of coconut oil and 200 g of the brand's date cream: 10 bags. */
    private static function recipe(array $changes = []): array
    {
        return array_replace([
            'sold' => 'bag', 'servings' => 10.0, 'weight' => 1000.0,
            'lines' => [self::line('شوفان', 400), self::line('زيت جوز الهند', 30), [...self::line('كريمة تمر', 200), 'key' => 'p1', 'ref' => 'p1']],
            'preparations' => [1 => ['name' => 'كريمة تمر', 'weight' => 400.0, 'lines' => [self::line('تمر', 200), self::line('ماء', 100)]]],
        ], $changes);
    }

    private static function line(string $food, float $amount, array $more = []): array
    {
        return [...['key' => "{$food}|1", 'ref' => "r-{$food}", 'food' => $food, 'form' => 'نيء', 'amount' => $amount, 'unit' => 'غ', 'size' => null, 'after' => false], ...$more];
    }

    /** @return array<string, array{array<string, mixed>, list<string>}> */
    public static function changes(): array
    {
        $lines = self::recipe()['lines'];

        return [
            'nothing' => [[], []],
            'an amount' => [['lines' => [$lines[0], self::line('زيت جوز الهند', 60), $lines[2]]], ['زيت جوز الهند من 30 غ لـ 60 غ']],
            'another order is the same recipe' => [['lines' => array_reverse($lines)], []],
            'a food added and one taken out' => [['lines' => [$lines[0], self::line('عسل', 12.5), $lines[2]]], ['انضاف عسل 12.5 غ', 'انشال زيت جوز الهند']],
            'the same food in another form is named with it' => [
                ['lines' => [self::line('شوفان', 400, ['key' => 'شوفان|2', 'form' => 'مطبوخ']), $lines[1], $lines[2]]],
                ['انضاف شوفان (مطبوخ) 400 غ', 'انشال شوفان (نيء)'],
            ],
            'another unit and size' => [['lines' => [self::line('شوفان', 2, ['unit' => 'حبة', 'size' => 'كبيرة']), $lines[1], $lines[2]]], ['شوفان من 400 غ لـ 2 حبة (كبيرة)']],
            'moved on top' => [['lines' => [$lines[0], self::line('زيت جوز الهند', 30, ['after' => true]), $lines[2]]], ['زيت جوز الهند صار على الوجه']],
            'another source of the numbers' => [['lines' => [self::line('شوفان', 400, ['ref' => 'other']), $lines[1], $lines[2]]], ['شوفان تغيّر مصدر أرقامه']],
            'the count, the weight and what is sold' => [
                ['servings' => 8.5, 'weight' => 950.0, 'sold' => 'box'],
                ['العدد من 10 لـ 8.5', 'الوزن النهائي للوصفة من 1,000 غ لـ 950 غ', 'بينباع: علبة بدل كيس'],
            ],
            'the weight taken out' => [['weight' => null], ['انشال الوزن النهائي للوصفة']],
            'inside a preparation' => [
                ['preparations' => [1 => ['name' => 'كريمة تمر', 'weight' => 450.0, 'lines' => [self::line('تمر', 300), self::line('ماء', 100)]]]],
                ['تمر بـ«كريمة تمر» من 200 غ لـ 300 غ', 'وزن «كريمة تمر» من 400 غ لـ 450 غ'],
            ],
        ];
    }

    /** @param  list<string>  $expected */
    #[DataProvider('changes')]
    public function test_it_says_what_changed(array $changes, array $expected): void
    {
        $this->assertSame($expected, RecipeDiff::between(self::recipe(), self::recipe($changes)));
    }

    public function test_a_recipe_read_back_from_the_database_is_the_same_recipe(): void
    {
        $kept = json_decode((string) json_encode(self::recipe()), true);

        $this->assertSame([], RecipeDiff::between($kept, self::recipe()));
    }

    public function test_without_a_kept_recipe_nothing_is_claimed(): void
    {
        $this->assertSame([], RecipeDiff::between(null, self::recipe()));
        $this->assertSame([], RecipeDiff::between(self::recipe(), null));
    }

    public function test_a_long_list_is_cut_short(): void
    {
        $this->assertSame('أ، ب', RecipeDiff::text(['أ', 'ب'], 2));
        $this->assertSame('أ، ب، وغيرها', RecipeDiff::text(['أ', 'ب', 'ج'], 2));
    }

    public function test_the_version_follows_the_recipe_and_can_leave_its_preparations_out(): void
    {
        $recipe = self::recipe();
        $cream = self::recipe(['preparations' => []]);

        $this->assertSame(RecipeSnapshots::version($recipe), RecipeSnapshots::version(self::recipe()));
        $this->assertNotSame(RecipeSnapshots::version($recipe), RecipeSnapshots::version(self::recipe(['weight' => 900.0])));
        $this->assertNotSame(RecipeSnapshots::version($recipe), RecipeSnapshots::version($cream));
        $this->assertSame(RecipeSnapshots::version($recipe, rowsOnly: true), RecipeSnapshots::version($cream, rowsOnly: true));
        $this->assertSame('', RecipeSnapshots::version(null));
    }
}
