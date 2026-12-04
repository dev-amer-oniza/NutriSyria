<?php

namespace Tests\Unit;

use App\Enums\ServingUnit;
use PHPUnit\Framework\TestCase;

/** What one serving is, in words (the owner's decision 6a). */
class ServingUnitTest extends TestCase
{
    public function test_a_plate_is_shared_out(): void
    {
        $plate = ServingUnit::Plate;

        $this->assertSame(['ربع الصحن', 'نص الصحن', 'تلت أرباع الصحن', 'الصحن كامل', 'صحن ونص', 'صحنين'],
            array_map(fn (float $a) => $plate->amount($a), [0.25, 0.5, 0.75, 1.0, 1.5, 2.0]));
        $this->assertSame('صحن واحد', $plate->one());
        $this->assertSame('العلبة كاملة', ServingUnit::Box->amount(1.0));
        $this->assertSame('علبة واحدة', ServingUnit::Box->one());
        $this->assertSame('كاستين', ServingUnit::Cup->amount(2.0));
    }

    public function test_a_piece_is_counted(): void
    {
        $piece = ServingUnit::Piece;

        $this->assertTrue($piece->countable());
        $this->assertFalse(ServingUnit::Sandwich->countable());
        $this->assertSame(['نص قطعة', 'قطعة واحدة', 'قطعتين', 'تلات قطع', 'ست قطع'],
            array_map(fn (float $a) => $piece->amount($a), [0.5, 1.0, 2.0, 3.0, 6.0]));
    }
}
