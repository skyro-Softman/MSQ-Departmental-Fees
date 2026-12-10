<?php

namespace App\Listeners;

use App\Events\PaymentConfirmed;
use App\Mail\ReceiptsIssued;
use App\Models\Payment;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Off unless EMAIL_RECEIPTS=true. A mail failure never affects the payment. */
class EmailReceipts
{
    public function handle(PaymentConfirmed $event): void
    {
        if (! config('fees.email_receipts')) {
            return;
        }

        $payment = Payment::with('student')->find($event->paymentId);
        $email = $payment?->student?->email;

        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new ReceiptsIssued($payment->id));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
