<?php

namespace App\Services;

use App\Events\PaymentConfirmed;
use App\Exceptions\CheckoutException;
use App\Exceptions\DuplicatePaymentException;
use App\Exceptions\GatewayException;
use App\Models\AcademicSession;
use App\Models\Body;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Models\Receipt;
use App\Models\Student;
use App\Services\Gateway\GatewayClient;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentService
{
    public const CONFIRMED = 'confirmed';
    public const ALREADY = 'already';
    public const FLAGGED = 'flagged';
    public const FAILED = 'failed';

    public function __construct(private GatewayClient $gateway, private FeeCalculator $calculator)
    {
    }

    // ------------------------------------------------------------------ quoting

    /** Active fees the student has not paid for this session. */
    public function outstandingFees(Student $student, AcademicSession $session): Collection
    {
        $paid = PaymentItem::whereNotNull('paid_key')
            ->whereHas('payment', fn ($q) => $q->where('student_id', $student->id)->where('session_id', $session->id))
            ->pluck('fee_id');

        return Fee::with('body')->where('is_active', true)->whereNotIn('id', $paid)->orderBy('id')->get();
    }

    /** @return array{fees:Collection, fee_total:int, charge:int, total:int} */
    public function quote(Student $student, AcademicSession $session): array
    {
        $fees = $this->outstandingFees($student, $session);
        $feeTotal = (int) $fees->sum('amount_kobo');

        return [
            'fees' => $fees,
            'fee_total' => $feeTotal,
            'charge' => $this->calculator->charge($feeTotal),
            'total' => $this->calculator->total($feeTotal),
        ];
    }

    // ------------------------------------------------------------------ starting a checkout

    /**
     * One checkout for every fee the student still owes. The amount comes from the database,
     * never from the browser.
     *
     * @throws CheckoutException with a message that is safe to show
     */
    public function startCheckout(Student $student): Payment
    {
        $session = AcademicSession::active() ?? throw new CheckoutException('No academic session is active yet.');
        $pendingKey = "{$student->id}-{$session->id}";

        // An earlier open checkout may already have been paid (missed webhook): settle it first.
        $open = Payment::where('pending_key', $pendingKey)->first();
        if ($open) {
            $this->settleQuietly($open);
            $open->refresh();
        }

        $fees = $this->outstandingFees($student, $session);

        if ($fees->isEmpty()) {
            throw new CheckoutException('You have already paid every fee for this session.');
        }

        $this->assertSettlementIsConfigured($fees);

        if ($open && $open->status === Payment::PENDING) {
            $sameFees = $this->signature($open->items()->get()->map(fn ($i) => [$i->fee_id, $i->amount_kobo]))
                === $this->signature($fees->map(fn ($f) => [$f->id, $f->amount_kobo]));
            $fresh = $open->created_at->gt(now()->subMinutes(config('fees.checkout_reuse_minutes')));

            if ($sameFees && $fresh) {
                if ($open->checkout_url) {
                    return $open;
                }

                throw new CheckoutException('Your checkout is being prepared. Try again in a moment.');
            }

            // Fees or amounts changed, or the link is old: close it. If it is somehow paid later,
            // the late success is still honoured (see confirm()).
            $this->closeAsAbandoned($open);
        }

        $quote = $this->quote($student, $session);

        try {
            $payment = DB::transaction(function () use ($student, $session, $pendingKey, $quote) {
                $payment = Payment::create([
                    'student_id' => $student->id,
                    'session_id' => $session->id,
                    'reference' => $this->newReference(),
                    'fee_amount_kobo' => $quote['fee_total'],
                    'gateway_charge_kobo' => $quote['charge'],
                    'total_kobo' => $quote['total'],
                    'status' => Payment::PENDING,
                    'pending_key' => $pendingKey,
                ]);

                foreach ($quote['fees'] as $fee) {
                    $payment->items()->create([
                        'fee_id' => $fee->id,
                        'body_id' => $fee->body_id,
                        'amount_kobo' => $fee->amount_kobo,   // snapshot: later fee changes never touch it
                    ]);
                }

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            // Two taps at once: the unique pending_key let only one through.
            $existing = Payment::where('pending_key', $pendingKey)->first();

            if ($existing && $existing->checkout_url) {
                return $existing;
            }

            throw new CheckoutException('Your checkout is being prepared. Try again in a moment.');
        }

        try {
            $init = $this->gateway->initialize($this->initializeParams($student, $session, $payment->load('items.body')));
            $payment->update(['checkout_url' => $init['authorization_url']]);
        } catch (GatewayException $e) {
            report($e);
            $payment->update(['status' => Payment::FAILED, 'pending_key' => null]);

            throw new CheckoutException('We could not reach the payment provider. Please try again in a few minutes.');
        }

        return $payment;
    }

    // ------------------------------------------------------------------ settling and confirming

    /**
     * Ask the gateway about a payment and act on the answer.
     *
     * @return string|null confirmed | already | flagged | failed, or null while still pending
     *
     * @throws GatewayException
     */
    public function handleVerified(Payment $payment): ?string
    {
        if ($payment->status === Payment::SUCCESSFUL) {
            return self::ALREADY;
        }

        $result = $this->gateway->verify($payment->reference);

        return match ($result['status']) {
            'success' => $this->confirm($payment, $result),
            'failed' => $this->markFailed($payment),
            default => null,
        };
    }

    /**
     * Turn a verified gateway success into receipts. Reference, amount and currency must all match.
     * One transaction: the payment, its items and the per-body receipt numbers commit together.
     *
     * @return string confirmed | already | flagged
     */
    public function confirm(Payment $payment, array $verified): string
    {
        if (
            $verified['reference'] !== $payment->reference
            || (int) $verified['amount'] !== (int) $payment->total_kobo
            || strtoupper($verified['currency']) !== 'NGN'
        ) {
            Log::warning('Payment verification mismatch', [
                'payment_id' => $payment->id, 'expected' => $payment->total_kobo, 'got' => $verified,
            ]);
            $this->flag($payment, 'amount_mismatch');

            return self::FLAGGED;
        }

        try {
            return DB::transaction(function () use ($payment) {
                $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === Payment::SUCCESSFUL) {
                    return self::ALREADY;       // replayed webhook or a second verify: nothing to do
                }

                $items = $locked->items()->orderBy('body_id')->orderBy('id')->get();

                // Lock the body rows in id order so two simultaneous payments cannot deadlock,
                // and so receipt numbers are allocated one payment at a time.
                $bodies = Body::whereIn('id', $items->pluck('body_id')->unique()->values())
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                $keys = [];
                foreach ($items as $item) {
                    $keys[$item->id] = "{$locked->student_id}-{$item->fee_id}-{$locked->session_id}";
                }

                if (PaymentItem::whereIn('paid_key', array_values($keys))->exists()) {
                    throw new DuplicatePaymentException;    // rolls everything back
                }

                foreach ($items as $item) {
                    $body = $bodies[$item->body_id];
                    $body->last_receipt_no = $body->last_receipt_no + 1;
                    $body->save();

                    $item->update(['paid_key' => $keys[$item->id]]);   // UNIQUE: the database also says no

                    Receipt::create([
                        'payment_item_id' => $item->id,
                        'body_id' => $body->id,
                        'receipt_no' => $body->last_receipt_no,
                        'receipt_code' => $body->receipt_prefix.'-'.str_pad((string) $body->last_receipt_no, 4, '0', STR_PAD_LEFT),
                        'verify_token' => Str::random(32),
                        'issued_at' => now(),
                    ]);
                }

                $locked->update([
                    'status' => Payment::SUCCESSFUL,
                    'paid_at' => now(),
                    'pending_key' => null,
                    'flag' => null,
                ]);

                DB::afterCommit(fn () => event(new PaymentConfirmed($locked->id)));

                return self::CONFIRMED;
            }, 3);   // up to 3 tries: MySQL can pick this transaction as a deadlock victim, and a retry is safe
        } catch (DuplicatePaymentException|UniqueConstraintViolationException) {
            // The student paid twice for a fee (for example an old checkout link paid late).
            // No receipt is issued; the super admin sees it on the exceptions list.
            Log::warning('Duplicate payment for an already-paid fee', ['payment_id' => $payment->id]);
            $this->flag($payment, 'duplicate_payment');

            return self::FLAGGED;
        }
    }

    public function markFailed(Payment $payment): string
    {
        Payment::whereKey($payment->id)->where('status', Payment::PENDING)
            ->update(['status' => Payment::FAILED, 'pending_key' => null, 'updated_at' => now()]);

        return self::FAILED;
    }

    public function closeAsAbandoned(Payment $payment): void
    {
        Payment::whereKey($payment->id)->where('status', Payment::PENDING)
            ->update(['status' => Payment::ABANDONED, 'pending_key' => null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ scheduled work

    /**
     * Re-check pending payments (covers missed webhooks). With $includeAbandoned it also
     * re-checks payments abandoned in the last three days, in case a student paid late.
     *
     * @return array{checked:int, confirmed:int, failed:int, errors:int}
     */
    public function reverifyPending(int $minAgeMinutes = 3, bool $includeAbandoned = false): array
    {
        $stats = ['checked' => 0, 'confirmed' => 0, 'failed' => 0, 'errors' => 0];

        $query = Payment::query()->where(function ($q) use ($minAgeMinutes, $includeAbandoned) {
            // Flagged payments are left to the super admin: re-checking them would only re-flag them.
            $q->where(fn ($w) => $w->where('status', Payment::PENDING)->whereNull('flag')
                ->where('created_at', '<=', now()->subMinutes($minAgeMinutes)));

            if ($includeAbandoned) {
                $q->orWhere(fn ($w) => $w->where('status', Payment::ABANDONED)->whereNull('flag')
                    ->where('created_at', '>=', now()->subDays(3)));
            }
        });

        // eachById, not each: the loop changes status, which would make offset paging skip rows.
        $query->eachById(function (Payment $payment) use (&$stats) {
            $stats['checked']++;

            try {
                $outcome = $this->handleVerified($payment);
            } catch (GatewayException $e) {
                report($e);
                $stats['errors']++;

                return;
            }

            if ($outcome === self::CONFIRMED) {
                $stats['confirmed']++;
            } elseif ($outcome === self::FAILED) {
                $stats['failed']++;
            }
        });

        return $stats;
    }

    /** Pending for longer than the limit: one last check, then abandon. Returns how many were abandoned. */
    public function abandonStale(): int
    {
        $abandoned = 0;

        Payment::where('status', Payment::PENDING)
            ->where('created_at', '<', now()->subHours(config('fees.abandon_after_hours')))
            ->eachById(function (Payment $payment) use (&$abandoned) {
                try {
                    $this->handleVerified($payment);
                } catch (GatewayException $e) {
                    report($e);

                    return;     // cannot tell: leave it for the next run
                }

                $payment->refresh();

                if ($payment->status === Payment::PENDING) {
                    $this->closeAsAbandoned($payment);
                    $abandoned++;
                }
            });

        return $abandoned;
    }

    // ------------------------------------------------------------------ helpers

    private function settleQuietly(Payment $payment): void
    {
        try {
            $this->handleVerified($payment);
        } catch (GatewayException $e) {
            report($e);
        }
    }

    private function flag(Payment $payment, string $flag): void
    {
        Payment::whereKey($payment->id)->update(['flag' => $flag, 'updated_at' => now()]);
    }

    private function assertSettlementIsConfigured(Collection $fees): void
    {
        if (! config('services.paystack.require_split')) {
            return;
        }

        $missing = $fees->filter(fn ($fee) => blank($fee->body->gateway_subaccount))
            ->map(fn ($fee) => $fee->body->code)->unique();

        if ($missing->isNotEmpty()) {
            throw new CheckoutException('Online payment for '.$missing->implode(', ').' is not set up yet. Please contact the department.');
        }
    }

    private function initializeParams(Student $student, AcademicSession $session, Payment $payment): array
    {
        // Each body's share is what it is owed. The charge stays with the main account, which
        // also bears Paystack's fee (bearer_type "account").
        $shares = [];
        foreach ($payment->items as $item) {
            $code = $item->body->gateway_subaccount;

            if ($code) {
                $shares[$code] = ($shares[$code] ?? 0) + $item->amount_kobo;
            }
        }

        $params = [
            'email' => $student->email,
            'amount' => $payment->total_kobo,
            'currency' => 'NGN',
            'reference' => $payment->reference,
            'callback_url' => route('payment.callback'),
            'metadata' => [
                'student_id' => $student->id,
                'reg_no' => $student->reg_no,
                'session' => $session->name,
                'payment_id' => $payment->id,
            ],
        ];

        if ($shares) {
            $params['split'] = [
                'type' => 'flat',
                'bearer_type' => 'account',
                'subaccounts' => array_map(
                    fn (string $code, int $share) => ['subaccount' => $code, 'share' => $share],
                    array_keys($shares),
                    array_values($shares),
                ),
            ];
        }

        return $params;
    }

    private function newReference(): string
    {
        return 'FP-'.now()->format('ymd').'-'.Str::upper(Str::random(10));
    }

    private function signature(Collection $pairs): string
    {
        return $pairs->map(fn ($p) => $p[0].':'.$p[1])->sort()->implode(',');
    }
}
