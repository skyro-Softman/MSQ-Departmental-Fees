<?php

namespace App\Events;

/** Fired after the confirmation transaction commits. M5 listens to build the PDFs and send emails. */
class PaymentConfirmed
{
    public function __construct(public int $paymentId)
    {
    }
}
