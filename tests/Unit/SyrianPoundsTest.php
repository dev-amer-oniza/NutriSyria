<?php

namespace Tests\Unit;

use App\Support\SyrianPounds;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SyrianPoundsTest extends TestCase
{
    /** @return array<string, array{mixed, int|false|null}> */
    public static function typed(): array
    {
        return [
            'plain' => ['350', 350],
            'a saved number' => [1250, 1250],
            'thousands' => ['1,250', 1250],
            'Arabic digits' => ['٣٥٠', 350],
            'Arabic digits with thousands' => ['١٬٢٥٠', 1250],
            'spaces around' => [' 350 ', 350],
            'left empty' => ['', null],
            'nothing' => [null, null],
            'zero' => ['0', 0],
            // Never guessed: 12.5 is not 125, and 1.250 could be either.
            'a fraction' => ['12.5', false],
            'a dot for thousands' => ['1.250', false],
            'an Arabic fraction' => ['١٢٫٥', false],
            'below zero' => ['-350', false],
            'words' => ['350 ل.س', false],
            'too long to be a number' => ['99999999999999999999', false],
        ];
    }

    #[DataProvider('typed')]
    public function test_reads_a_typed_price(mixed $typed, int|false|null $price): void
    {
        $this->assertSame($price, SyrianPounds::read($typed));
    }

    public function test_writes_it_with_its_old_amount(): void
    {
        $this->assertSame('1,250 ل.س', SyrianPounds::text(1250));
        $this->assertSame('350 جديدة = 35,000 قديمة', SyrianPounds::inOld(350));
    }
}
