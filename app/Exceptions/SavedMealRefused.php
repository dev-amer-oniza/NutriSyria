<?php

namespace App\Exceptions;

use RuntimeException;

/** A meal that cannot be kept now (the list is full), said to the person. */
class SavedMealRefused extends RuntimeException
{
    public function __construct(string $message, public readonly bool $full = false)
    {
        parent::__construct($message);
    }
}
