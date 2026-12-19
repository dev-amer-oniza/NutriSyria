<?php

namespace App\Exceptions;

use RuntimeException;

/** "صوّر واكتب شو أكلت" could not fill the plate; the message is for the person, in Syrian Arabic. */
class MealScanUnavailable extends RuntimeException {}
