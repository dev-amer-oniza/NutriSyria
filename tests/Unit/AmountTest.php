<?php

namespace Tests\Unit;

use App\Support\Amount;
use PHPUnit\Framework\TestCase;

class AmountTest extends TestCase
{
    /** The owner's decision 5a: two decimals in the panel, always, and rounded only here. */
    public function test_a_value_keeps_two_decimals_and_says_when_it_is_at_least(): void
    {
        $this->assertSame('289.38', Amount::value(289.379));
        $this->assertSame('8.00', Amount::value(8));
        $this->assertSame('0.00', Amount::value(0));
        $this->assertSame('1,204.50', Amount::value(1204.5));
        $this->assertSame('6.40+', Amount::value(6.4, atLeast: true));
        // Not known is not zero.
        $this->assertSame('—', Amount::value(null));
        $this->assertSame('—', Amount::value(null, atLeast: true));
    }
}
