<?php

namespace Tests\Feature;

use App\Exceptions\GatewayException;
use App\Models\AcademicSession;
use App\Models\Body;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Models\Receipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayments();
    }

    public function test_one_checkout_covers_every_unpaid_fee_and_the_server_sets_the_amount(): void
    {
        $student = $this->activatedStudent();

        // The browser tries to dictate the amount and the fees. All of it is ignored.
        $this->actingAs($student, 'student')
            ->post('/pay', ['amount' => 1, 'total_kobo' => 1, 'fee_id' => 999])
            ->assertRedirect();

        $payment = Payment::firstOrFail();
        $session = AcademicSession::active();

        $this->assertSame(220000, $payment->fee_amount_kobo);
        $this->assertSame(3351, $payment->gateway_charge_kobo);
        $this->assertSame(223351, $payment->total_kobo);
        $this->assertSame('pending', $payment->status);
        $this->assertSame("{$student->id}-{$session->id}", $payment->pending_key);
        $this->assertCount(3, $payment->items);
        $this->assertStringStartsWith('FP-', $payment->reference);

        $sent = $this->gateway->initialized[0];
        $this->assertSame(223351, $sent['amount']);
        $this->assertSame('NGN', $sent['currency']);
        $this->assertSame($student->email, $sent['email']);
        $this->assertSame($payment->reference, $sent['reference']);

        // Dynamic split: each body gets exactly its fee, the charge stays with the main account.
        $this->assertSame('flat', $sent['split']['type']);
        $this->assertSame('account', $sent['split']['bearer_type']);
        $shares = collect($sent['split']['subaccounts'])->pluck('share', 'subaccount')->all();
        $this->assertEquals(['ACCT_nacos' => 100000, 'ACCT_sot' => 50000, 'ACCT_jase' => 70000], $shares);
        $this->assertSame(220000, array_sum($shares));
    }

    public function test_the_student_is_sent_to_the_gateway_checkout_page(): void
    {
        $student = $this->activatedStudent();

        $response = $this->actingAs($student, 'student')->post('/pay');

        $response->assertRedirect(Payment::firstOrFail()->checkout_url);
        $this->assertStringStartsWith('https://checkout.test/', Payment::first()->checkout_url);
    }

    public function test_tapping_pay_twice_reuses_the_open_checkout(): void
    {
        $student = $this->activatedStudent();

        $first = $this->actingAs($student, 'student')->post('/pay');
        $second = $this->actingAs($student, 'student')->post('/pay');

        $this->assertSame(1, Payment::count());
        $this->assertCount(1, $this->gateway->initialized, 'the gateway must be asked only once');
        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
    }

    public function test_checkout_is_refused_when_a_body_has_no_subaccount(): void
    {
        Body::where('code', 'JASE')->update(['gateway_subaccount' => null]);
        $student = $this->activatedStudent();

        $this->actingAs($student, 'student')->post('/pay')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error');

        $this->assertSame(0, Payment::count());
        $this->assertSame([], $this->gateway->initialized);
    }

    public function test_a_fully_paid_student_cannot_start_another_checkout(): void
    {
        $student = $this->activatedStudent();
        $this->payInFull($student);

        $this->actingAs($student, 'student')->post('/pay')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error');

        $this->assertSame(1, Payment::count());
        $this->assertSame(3, PaymentItem::whereNotNull('paid_key')->count());
    }

    public function test_a_later_checkout_covers_only_what_is_still_owed(): void
    {
        $student = $this->activatedStudent();
        Fee::where('name', 'SOT fee')->update(['is_active' => false]);
        $this->payInFull($student);                       // pays NACOS + JASE

        Fee::where('name', 'SOT fee')->update(['is_active' => true]);
        $second = $this->checkout($student);

        $this->assertSame(50000, $second->fee_amount_kobo);
        $this->assertSame(50762, $second->total_kobo);
        $this->assertCount(1, $second->items);
        $this->assertSame('SOT fee', $second->items->first()->fee->name);
    }

    public function test_a_fee_change_after_checkout_does_not_touch_the_open_payment_or_its_receipt(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->checkout($student);

        Fee::where('name', 'NACOS fee')->update(['amount_kobo' => 500000]);   // after the student is charged
        $this->gateway->succeed($payment);
        $this->webhook($payment)->assertOk();

        $nacosItem = PaymentItem::where('payment_id', $payment->id)
            ->whereHas('fee', fn ($q) => $q->where('name', 'NACOS fee'))->firstOrFail();

        $this->assertSame(100000, $nacosItem->amount_kobo);
        $this->assertSame('successful', $payment->fresh()->status);
    }

    public function test_an_old_checkout_is_closed_and_replaced_when_the_fee_changes(): void
    {
        $student = $this->activatedStudent();
        $first = $this->checkout($student);

        Fee::where('name', 'NACOS fee')->update(['amount_kobo' => 150000]);
        $second = $this->checkout($student);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame('abandoned', $first->fresh()->status);
        $this->assertNull($first->fresh()->pending_key);
        $this->assertSame(270000, $second->fee_amount_kobo);
    }

    public function test_a_stale_open_checkout_that_was_actually_paid_is_settled_instead_of_duplicated(): void
    {
        $student = $this->activatedStudent();
        $first = $this->checkout($student);

        $this->gateway->succeed($first);            // paid at the gateway, webhook never arrived
        $this->travel(31)->minutes();

        $this->actingAs($student, 'student')->post('/pay')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error');             // "already paid every fee"

        $this->assertSame('successful', $first->fresh()->status);
        $this->assertSame(1, Payment::count());
        $this->assertSame(3, Receipt::count());
    }

    public function test_a_gateway_outage_leaves_no_open_checkout_and_the_student_can_retry(): void
    {
        $student = $this->activatedStudent();

        $this->gateway->failInitialize = new GatewayException('down');
        $this->actingAs($student, 'student')->post('/pay')->assertRedirect('/dashboard')->assertSessionHas('error');

        $failed = Payment::firstOrFail();
        $this->assertSame('failed', $failed->status);
        $this->assertNull($failed->pending_key);

        $this->gateway->failInitialize = null;
        $this->actingAs($student, 'student')->post('/pay')->assertRedirect();

        $this->assertSame(2, Payment::count());
        $this->assertSame(1, Payment::where('status', 'pending')->count());
    }

    public function test_the_checkout_summary_shows_fee_charge_and_total(): void
    {
        $student = $this->activatedStudent();

        $this->actingAs($student, 'student')->get('/checkout')
            ->assertOk()
            ->assertSee('₦2,200.00')
            ->assertSee('₦33.51')
            ->assertSee('₦2,233.51');

        $this->assertSame(0, Payment::count(), 'viewing the summary creates nothing');
    }

    public function test_callback_shows_pending_then_paid_and_confirms_without_a_webhook(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->checkout($student);

        $this->actingAs($student, 'student')->get('/payment/callback?reference='.$payment->reference)
            ->assertOk()
            ->assertSee('Confirming your payment');
        $this->assertSame(0, Receipt::count(), 'no receipt before the gateway confirms');

        $this->gateway->succeed($payment);
        Cache::forget("callback-verify:{$payment->id}");

        $this->actingAs($student, 'student')->get('/payment/callback?reference='.$payment->reference)
            ->assertOk()
            ->assertSee('Payment successful')
            ->assertSee('NACOS-0001');

        $this->assertSame('successful', $payment->fresh()->status);
    }

    public function test_callback_does_not_hammer_the_gateway(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->checkout($student);
        $before = $this->gateway->verifyCalls;

        foreach (range(1, 5) as $_) {
            $this->actingAs($student, 'student')->get('/payment/callback?reference='.$payment->reference)->assertOk();
        }

        $this->assertSame($before + 1, $this->gateway->verifyCalls);
    }

    public function test_a_failed_payment_shows_try_again_and_the_student_can_retry(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->checkout($student);

        $this->gateway->fail($payment);
        Cache::forget("callback-verify:{$payment->id}");

        $this->actingAs($student, 'student')->get('/payment/callback?reference='.$payment->reference)
            ->assertOk()->assertSee('Payment not completed');

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->pending_key);
        $this->assertSame(0, Receipt::count());

        $this->checkout($student);
        $this->assertSame(2, Payment::count());
    }

    public function test_a_student_cannot_open_someone_elses_payment(): void
    {
        $owner = $this->activatedStudent();
        $other = $this->activatedStudent();
        $payment = $this->checkout($owner);

        $this->actingAs($other, 'student')->get('/payment/callback?reference='.$payment->reference)->assertNotFound();
        $this->actingAs($other, 'student')->get('/payment/callback?reference=NOPE')->assertNotFound();
    }

    public function test_the_dashboard_shows_paid_pending_and_unpaid(): void
    {
        $student = $this->activatedStudent();
        Fee::where('name', 'SOT fee')->update(['is_active' => false]);
        $this->payInFull($student);                          // NACOS + JASE paid
        Fee::where('name', 'SOT fee')->update(['is_active' => true]);

        $this->actingAs($student, 'student')->get('/dashboard')
            ->assertOk()
            ->assertSee('Pay ₦507.62');

        $this->checkout($student);

        $this->actingAs($student, 'student')->get('/dashboard')->assertOk()->assertSee('Pending');
    }

    public function test_guests_cannot_reach_checkout(): void
    {
        $this->get('/checkout')->assertRedirect('/login');
        $this->post('/pay')->assertRedirect('/login');
        $this->get('/payment/callback?reference=x')->assertRedirect('/login');
    }
}
