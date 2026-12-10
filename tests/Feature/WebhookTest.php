<?php

namespace Tests\Feature;

use App\Models\Body;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Models\Receipt;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayments();
    }

    public function test_a_confirmed_payment_issues_one_receipt_per_body(): void   // T-04
    {
        $student = $this->activatedStudent();
        $payment = $this->checkout($student);
        $this->gateway->succeed($payment);

        $this->webhook($payment)->assertOk()->assertJson(['status' => 'confirmed']);

        $payment->refresh();
        $this->assertSame('successful', $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertNull($payment->pending_key);

        $this->assertSame(3, Receipt::count());
        $codes = Receipt::orderBy('id')->pluck('receipt_code')->sort()->values()->all();
        $this->assertSame(['JASE-0001', 'NACOS-0001', 'SOT-0001'], $codes);

        foreach (Receipt::all() as $receipt) {
            $this->assertSame(32, strlen($receipt->verify_token));
            $this->assertSame($receipt->body_id, $receipt->item->body_id);
        }
        $this->assertSame(3, Receipt::distinct()->count('verify_token'));

        foreach (PaymentItem::where('payment_id', $payment->id)->get() as $item) {
            $this->assertSame("{$student->id}-{$item->fee_id}-{$payment->session_id}", $item->paid_key);
        }

        foreach (Body::all() as $body) {
            $this->assertSame(1, $body->last_receipt_no);
        }

        $this->assertNotNull(WebhookEvent::firstOrFail()->processed_at);
    }

    public function test_a_forged_webhook_is_rejected_and_changes_nothing(): void   // T-06
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment);

        $this->webhook($payment, [], 'not-a-real-signature')->assertStatus(401);
        $this->webhook($payment, [], str_repeat('0', 128))->assertStatus(401);

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(0, Receipt::count());
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_a_webhook_with_no_signature_is_rejected(): void
    {
        $payment = $this->checkout($this->activatedStudent());

        $this->call('POST', '/webhooks/gateway', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"event":"charge.success"}')
            ->assertStatus(401);
    }

    public function test_nothing_works_without_a_configured_secret(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        config(['services.paystack.secret' => '']);

        // Signed with an empty key, which an attacker could also do: must still be refused.
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $payment->reference]]);
        $this->call('POST', '/webhooks/gateway', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, ''),
        ], $body)->assertStatus(401);
    }

    public function test_a_valid_signature_alone_is_not_enough_the_gateway_must_agree(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        // The gateway's verify API still says pending.

        $this->webhook($payment)->assertOk()->assertJson(['status' => 'pending']);

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(0, Receipt::count());
    }

    public function test_a_wrong_amount_is_flagged_and_never_confirmed(): void   // T-07
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment, $payment->total_kobo - 100);

        $this->webhook($payment)->assertOk()->assertJson(['status' => 'flagged']);

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
        $this->assertSame('amount_mismatch', $payment->flag);
        $this->assertSame(0, Receipt::count());
        $this->assertSame(0, PaymentItem::whereNotNull('paid_key')->count());
    }

    public function test_a_wrong_currency_is_flagged_and_never_confirmed(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment, null, 'USD');

        $this->webhook($payment)->assertOk()->assertJson(['status' => 'flagged']);

        $this->assertSame('amount_mismatch', $payment->fresh()->flag);
        $this->assertSame(0, Receipt::count());
    }

    public function test_the_same_webhook_delivered_twice_makes_one_set_of_receipts(): void   // T-08
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment);

        $this->webhook($payment, ['id' => 555001])->assertOk()->assertJson(['status' => 'confirmed']);
        $this->webhook($payment, ['id' => 555001])->assertOk()->assertJson(['status' => 'duplicate']);

        $this->assertSame(3, Receipt::count());
        $this->assertSame(1, WebhookEvent::count());
    }

    public function test_a_replay_with_a_new_event_id_still_makes_no_second_receipt(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment);

        $this->webhook($payment, ['id' => 555010])->assertOk();
        $this->webhook($payment, ['id' => 555011])->assertOk()->assertJson(['status' => 'already']);

        $this->assertSame(3, Receipt::count());
        foreach (Body::all() as $body) {
            $this->assertSame(1, $body->last_receipt_no, 'counter must not move on a replay');
        }
    }

    public function test_an_unknown_reference_is_acknowledged_and_ignored(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $payment->reference = 'SOMEONE-ELSES-REF';

        $this->webhook($payment)->assertOk()->assertJson(['status' => 'unknown reference']);

        $this->assertSame(0, Receipt::count());
    }

    public function test_other_event_types_are_ignored(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment);

        $this->webhook($payment, [], null, 'transfer.success')->assertOk()->assertJson(['status' => 'ignored']);

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_when_the_gateway_is_unreachable_the_webhook_asks_for_a_retry(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->unreachable();

        $this->webhook($payment, ['id' => 555020])->assertStatus(503);

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull(WebhookEvent::firstOrFail()->processed_at, 'not marked processed, so a retry is handled');

        $this->gateway->failVerify = null;
        $this->gateway->succeed($payment);
        $this->webhook($payment, ['id' => 555020])->assertOk()->assertJson(['status' => 'confirmed']);
        $this->assertSame(3, Receipt::count());
    }

    public function test_receipt_numbers_are_sequential_per_body_across_students(): void   // T-10 (sequential part)
    {
        $this->payInFull($this->activatedStudent());
        $this->payInFull($this->activatedStudent());
        $this->payInFull($this->activatedStudent());

        foreach (['NACOS', 'SOT', 'JASE'] as $code) {
            $numbers = Receipt::whereHas('body', fn ($q) => $q->where('code', $code))->orderBy('receipt_no')->pluck('receipt_no')->all();
            $this->assertSame([1, 2, 3], $numbers, $code);
        }

        $this->assertSame(9, Receipt::distinct()->count('receipt_code'));
        $this->assertSame(3, Body::where('code', 'NACOS')->value('last_receipt_no'));
    }

    public function test_numbering_continues_from_the_paper_books(): void
    {
        Body::where('code', 'NACOS')->update(['last_receipt_no' => 131]);

        $this->payInFull($this->activatedStudent());

        $this->assertSame('NACOS-0132', Receipt::whereHas('body', fn ($q) => $q->where('code', 'NACOS'))->value('receipt_code'));
    }

    public function test_two_fees_from_one_body_in_one_checkout_get_consecutive_numbers(): void
    {
        $nacos = Body::where('code', 'NACOS')->firstOrFail();
        \App\Models\Fee::create(['body_id' => $nacos->id, 'name' => 'NACOS dinner', 'amount_kobo' => 30000, 'is_active' => true]);

        $payment = $this->checkout($this->activatedStudent());

        // Both NACOS fees go to the same subaccount as one combined share.
        $shares = collect($this->gateway->initialized[0]['split']['subaccounts'])->pluck('share', 'subaccount')->all();
        $this->assertSame(130000, $shares['ACCT_nacos']);

        $this->gateway->succeed($payment);
        $this->webhook($payment)->assertOk();

        $numbers = Receipt::whereHas('body', fn ($q) => $q->where('code', 'NACOS'))->orderBy('receipt_no')->pluck('receipt_no')->all();
        $this->assertSame([1, 2], $numbers);
        $this->assertSame(2, Body::where('code', 'NACOS')->value('last_receipt_no'));
    }

    public function test_the_database_itself_refuses_a_second_paid_key(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->payInFull($student);
        $paid = $payment->items()->firstOrFail();

        $second = Payment::create([
            'student_id' => $student->id, 'session_id' => $payment->session_id, 'reference' => 'FP-MANUAL',
            'fee_amount_kobo' => 100000, 'gateway_charge_kobo' => 0, 'total_kobo' => 100000, 'status' => 'pending',
        ]);
        $item = PaymentItem::create(['payment_id' => $second->id, 'fee_id' => $paid->fee_id, 'body_id' => $paid->body_id, 'amount_kobo' => 100000]);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $item->update(['paid_key' => $paid->paid_key]);
    }
}
