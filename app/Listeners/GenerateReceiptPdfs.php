<?php

namespace App\Listeners;

use App\Events\PaymentConfirmed;
use App\Models\Payment;
use App\Services\ReceiptService;
use Throwable;

/**
 * Builds the PDFs once a payment is confirmed. A failure here never undoes the payment:
 * the download button builds a missing PDF on demand.
 */
class GenerateReceiptPdfs
{
    public function __construct(private ReceiptService $receipts)
    {
    }

    public function handle(PaymentConfirmed $event): void
    {
        if (! config('fees.build_pdfs_on_confirm', true)) {
            return;
        }

        $payment = Payment::with('items.receipt')->find($event->paymentId);

        foreach ($payment?->items ?? [] as $item) {
            if (! $item->receipt) {
                continue;
            }

            try {
                $this->receipts->ensurePdf($item->receipt);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
