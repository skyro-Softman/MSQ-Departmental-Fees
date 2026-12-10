<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown inside the confirmation transaction to roll it back when a fee is already paid. */
class DuplicatePaymentException extends RuntimeException
{
}
