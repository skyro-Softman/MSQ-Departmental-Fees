<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Body;
use App\Models\Payment;
use App\Models\Receipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

class ReconciliationTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayments();
    }

    // ----------------------------------------------------------------- missed webhooks (T-12)

    public function test_the_reverify_job_confirms_a_payment_whose_webhook_never_came(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment);

        $this->travel(5)->minutes();
        $this->artisan('payments:reverify')->assertSuccessful();

        $this->assertSame('successful', $payment->fresh()->status);
        $this->assertSame(3, Receipt::count());
    }

    public function test_the_reverify_job_leaves_fresh_payments_alone(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment);
        $calls = $this->gateway->verifyCalls;

        $this->artisan('payments:reverify')->assertSuccessful();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame($calls, $this->gateway->verifyCalls);
    }

    public function test_the_reverify_job_marks_failures_and_frees_the_student_to_retry(): void   // T-11
    {
        $student = $this->activatedStudent();
        $payment = $this->checkout($student);
        $this->gateway->fail($payment);

        $this->travel(5)->minutes();
        $this->artisan('payments:reverify')->assertSuccessful();

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->pending_key);
        $this->assertSame(0, Receipt::count());

        $this->checkout($student);
        $this->assertSame(2, Payment::count());
    }

    public function test_the_reverify_job_survives_a_gateway_outage(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->unreachable();

        $this->travel(5)->minutes();
        $this->artisan('payments:reverify')->assertSuccessful();

        $this->assertSame('pending', $payment->fresh()->status);
    }

    // ----------------------------------------------------------------- abandoning

    public function test_payments_pending_for_a_day_are_abandoned(): void
    {
        $payment = $this->checkout($this->activatedStudent());

        $this->travel(25)->hours();
        $this->artisan('payments:abandon-stale')->assertSuccessful();

        $payment->refresh();
        $this->assertSame('abandoned', $payment->status);
        $this->assertNull($payment->pending_key);
    }

    public function test_abandoning_checks_the_gateway_first_so_a_paid_payment_is_not_lost(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment);

        $this->travel(25)->hours();
        $this->artisan('payments:abandon-stale')->assertSuccessful();

        $this->assertSame('successful', $payment->fresh()->status);
        $this->assertSame(3, Receipt::count());
    }

    public function test_abandoning_leaves_a_payment_alone_when_the_gateway_cannot_be_reached(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->unreachable();

        $this->travel(25)->hours();
        $this->artisan('payments:abandon-stale')->assertSuccessful();

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_a_late_success_on_an_abandoned_payment_is_honoured(): void
    {
        $payment = $this->checkout($this->activatedStudent());

        $this->travel(25)->hours();
        $this->artisan('payments:abandon-stale');
        $this->assertSame('abandoned', $payment->fresh()->status);

        $this->gateway->succeed($payment);                 // the student paid late after all
        $this->webhook($payment)->assertOk()->assertJson(['status' => 'confirmed']);

        $this->assertSame('successful', $payment->fresh()->status);
        $this->assertSame(3, Receipt::count());
    }

    public function test_the_hourly_job_finds_a_late_payment_whose_webhook_was_missed(): void
    {
        $payment = $this->checkout($this->activatedStudent());

        $this->travel(25)->hours();
        $this->artisan('payments:abandon-stale');

        $this->gateway->succeed($payment);
        $this->artisan('payments:reverify --abandoned')->assertSuccessful();

        $this->assertSame('successful', $payment->fresh()->status);
    }

    // ----------------------------------------------------------------- duplicates

    public function test_a_late_payment_on_an_old_link_for_fees_already_paid_is_flagged_not_receipted(): void
    {
        $student = $this->activatedStudent();

        $old = $this->checkout($student);
        $this->travel(25)->hours();
        $this->artisan('payments:abandon-stale');                   // old link abandoned

        $this->payInFull($student);                                  // pays everything on a new checkout
        $this->assertSame(3, Receipt::count());

        $this->gateway->succeed($old);                               // ...then the old link gets paid too
        $this->webhook($old)->assertOk()->assertJson(['status' => 'flagged']);

        $old->refresh();
        $this->assertSame('duplicate_payment', $old->flag);
        $this->assertNotSame('successful', $old->status);
        $this->assertSame(3, Receipt::count(), 'no extra receipts');
        foreach (Body::all() as $body) {
            $this->assertSame(1, $body->last_receipt_no, 'the rolled-back transaction must not burn a number');
        }
    }

    // ----------------------------------------------------------------- exceptions list (FR-19)

    public function test_old_pending_and_flagged_payments_appear_for_the_super_admin(): void
    {
        $stuck = $this->checkout($this->activatedStudent());
        $fresh = $this->checkout($this->activatedStudent());
        $stuck->forceFill(['created_at' => now()->subHours(2)])->save();

        $flagged = $this->checkout($this->activatedStudent());
        $flagged->update(['flag' => 'amount_mismatch']);

        $page = $this->actingAs($this->super, 'admin')->get('/admin/exceptions')->assertOk();

        $page->assertSee($stuck->reference);
        $page->assertSee($flagged->reference);
        $page->assertDontSee($fresh->reference);
    }

    public function test_the_exceptions_pages_are_super_admin_only(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $officer = \App\Models\Admin::create([
            'body_id' => Body::where('code', 'NACOS')->value('id'), 'name' => 'Officer',
            'email' => 'officer@example.test', 'password' => 'Passw0rd-long', 'role' => 'body',
        ]);

        $this->actingAs($officer, 'admin')->get('/admin/exceptions')->assertForbidden();
        $this->actingAs($officer, 'admin')->post("/admin/payments/{$payment->id}/recheck")->assertForbidden();
        $this->actingAs($officer, 'admin')->post("/admin/payments/{$payment->id}/resolve")->assertForbidden();
    }

    public function test_recheck_confirms_a_stuck_payment_and_is_audited(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->gateway->succeed($payment);

        $this->actingAs($this->super, 'admin')->post("/admin/payments/{$payment->id}/recheck")
            ->assertRedirect()->assertSessionHas('status');

        $this->assertSame('successful', $payment->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment_rechecked', 'admin_id' => $this->super->id]);
    }

    public function test_marking_a_flagged_payment_handled_closes_it_and_is_audited(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $payment->update(['flag' => 'duplicate_payment']);

        $this->actingAs($this->super, 'admin')->post("/admin/payments/{$payment->id}/resolve")->assertRedirect();

        $payment->refresh();
        $this->assertNull($payment->flag);
        $this->assertSame('abandoned', $payment->status);
        $this->assertSame('duplicate_payment', AuditLog::where('action', 'payment_flag_resolved')->firstOrFail()->details['flag']);
    }

    public function test_a_successful_payment_cannot_be_dismissed(): void
    {
        $payment = $this->payInFull($this->activatedStudent());

        $this->actingAs($this->super, 'admin')->post("/admin/payments/{$payment->id}/resolve")->assertStatus(422);

        $this->assertSame('successful', $payment->fresh()->status);
    }
}
