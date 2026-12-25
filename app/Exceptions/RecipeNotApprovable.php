<?php

namespace App\Exceptions;

use RuntimeException;

/** A recipe's numbers cannot become official as they are; the message says why, for the person approving. */
class RecipeNotApprovable extends RuntimeException {}
