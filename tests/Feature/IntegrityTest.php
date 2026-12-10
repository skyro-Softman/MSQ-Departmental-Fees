<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Receipt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

/**
 * The application code is the first line of defence; these prove the database refuses the same
 * mistakes even if the code were wrong or two requests raced (T-09, T-10).
 */
class IntegrityTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayments();
    }

    public function test_the_database_refuses_a_duplicate_receipt_number_within_a_body(): void
    {
        $this->payInFull($this->activatedStudent());
        $this->payInFull($this->activatedStudent());

        $first = Receipt::whereHas('body', fn ($q) => $q->where('code', 'NACOS'))->orderBy('receipt_no')->first();
        $second = Receipt::where('body_id', $first->body_id)->where('id', '!=', $first->id)->firstOrFail();

        $this->expectException(UniqueConstraintViolationException::class);
        $second->update(['receipt_no' => $first->receipt_no]);
    }

    public function test_the_database_refuses_a_duplicate_receipt_code(): void
    {
        $this->payInFull($this->activatedStudent());

        [$a, $b] = Receipt::orderBy('id')->take(2)->get()->all();

        $this->expectException(UniqueConstraintViolationException::class);
        $b->update(['receipt_code' => $a->receipt_code]);
    }

    public function test_one_payment_item_can_only_ever_have_one_receipt(): void
    {
        $this->payInFull($this->activatedStudent());
        $receipt = Receipt::firstOrFail();

        $this->expectException(UniqueConstraintViolationException::class);
        Receipt::create([
            'payment_item_id' => $receipt->payment_item_id, 'body_id' => $receipt->body_id, 'receipt_no' => 999,
            'receipt_code' => 'X-0999', 'verify_token' => str_repeat('a', 32), 'issued_at' => now(),
        ]);
    }

    public function test_the_database_refuses_two_open_checkouts_for_one_student_and_session(): void
    {
        $payment = $this->checkout($this->activatedStudent());

        $this->expectException(UniqueConstraintViolationException::class);
        Payment::create([
            'student_id' => $payment->student_id, 'session_id' => $payment->session_id, 'reference' => 'FP-OTHER',
            'fee_amount_kobo' => 1, 'gateway_charge_kobo' => 0, 'total_kobo' => 1,
            'status' => 'pending', 'pending_key' => $payment->pending_key,
        ]);
    }

    public function test_the_database_refuses_a_duplicate_gateway_reference(): void
    {
        $payment = $this->checkout($this->activatedStudent());

        $this->expectException(UniqueConstraintViolationException::class);
        Payment::create([
            'student_id' => $payment->student_id, 'session_id' => $payment->session_id, 'reference' => $payment->reference,
            'fee_amount_kobo' => 1, 'gateway_charge_kobo' => 0, 'total_kobo' => 1, 'status' => 'failed',
        ]);
    }

    public function test_deleting_a_paid_payment_item_or_body_is_blocked_by_foreign_keys(): void
    {
        $payment = $this->payInFull($this->activatedStudent());

        // SQLite only enforces foreign keys when asked; Laravel turns that on for sqlite connections.
        $this->expectException(\Illuminate\Database\QueryException::class);
        \Illuminate\Support\Facades\DB::table('bodies')->where('code', 'NACOS')->delete();
    }
}
