<?php

namespace App\Exceptions;

use RuntimeException;

/** A receipt that cannot be sent now (one is already waiting, or payment is not set up yet), said to the person. */
class SubscriptionRefused extends RuntimeException {}
