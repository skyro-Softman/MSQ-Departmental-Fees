<?php

namespace App\Mail;

use App\Models\Payment;
use App\Models\Receipt;
use App\Services\ReceiptService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** FR-28: a copy of the receipts, with the PDFs attached. */
class ReceiptsIssued extends Mailable
{
    public function __construct(public int $paymentId)
    {
    }

    private function payment(): Payment
    {
        return Payment::with('student', 'items.fee', 'items.receipt')->findOrFail($this->paymentId);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your payment receipts');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.receipts', with: ['payment' => $this->payment()]);
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $service = app(ReceiptService::class);

        return $this->payment()->items
            ->map(fn ($item) => $item->receipt)
            ->filter()
            ->map(fn (Receipt $receipt) => Attachment::fromStorageDisk('local', $service->ensurePdf($receipt))
                ->as($receipt->receipt_code.'.pdf')
                ->withMime('application/pdf'))
            ->values()
            ->all();
    }
}
