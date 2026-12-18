<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The user has no free AI request, no credit and no active subscription left.
 */
class InsufficientAiCreditsException extends RuntimeException
{
    //
}
