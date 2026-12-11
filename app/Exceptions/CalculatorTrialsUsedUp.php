<?php

namespace App\Exceptions;

use RuntimeException;

/** The person used their free calculator trials: the analysis is refused, and the page offers the subscription. */
class CalculatorTrialsUsedUp extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('خلصت تجاربك المجانية بالحاسبة.');
    }
}
