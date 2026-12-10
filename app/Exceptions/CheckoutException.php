<?php

namespace App\Exceptions;

use RuntimeException;

/** A checkout cannot start. The message is safe to show to the student. */
class CheckoutException extends RuntimeException
{
}
