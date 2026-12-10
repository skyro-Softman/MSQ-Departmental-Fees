<?php

namespace Tests\Support;

use App\Models\Admin;
use App\Models\Body;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Gateway\GatewayClient;
use Database\Seeders\DatabaseSeeder;

trait PaymentTestHelpers
{
    protected FakeGateway $gateway;
    protected Admin $super;
    private static int $studentCounter = 0;
    private static int $eventCounter = 1000;

    protected function setUpPayments(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (Body::all() as $body) {
            $body->update(['gateway_subaccount' => 'ACCT_'.strtolower($body->code)]);
        }

        config([
            'services.paystack.secret' => 'sk_test_secret',
            'services.paystack.require_split' => true,
        ]);

        $this->gateway = new FakeGateway;
        $this->app->instance(GatewayClient::class, $this->gateway);

        $this->super = Admin::where('role', 'super')->firstOrFail();
    }

    protected function activatedStudent(array $overrides = []): Student
    {
        $n = ++self::$studentCounter;

        return Student::create(array_merge([
            'reg_no' => sprintf('CST/ND/26/%04d', $n),
            'full_name' => "Student Number {$n}",
            'level' => 'ND I',
            'phone' => sprintf('0803%07d', $n),
            'email' => "student{$n}@example.test",
            'password' => 'S3cretPass!',
            'activated_at' => now(),
        ], $overrides));
    }

    /** Student taps Pay: returns the pending payment that was created. */
    protected function checkout(Student $student): Payment
    {
        $this->actingAs($student, 'student')->post('/pay')->assertRedirect();

        return Payment::where('student_id', $student->id)->latest('id')->firstOrFail();
    }

    /** Deliver a charge.success webhook, signed as Paystack would sign it. */
    protected function webhook(Payment $payment, array $dataOverrides = [], ?string $signature = null, ?string $event = 'charge.success')
    {
        $body = json_encode([
            'event' => $event,
            'data' => array_merge([
                'id' => ++self::$eventCounter,
                'reference' => $payment->reference,
                'amount' => $payment->total_kobo,
                'currency' => 'NGN',
                'status' => 'success',
            ], $dataOverrides),
        ]);

        return $this->call('POST', '/webhooks/gateway', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature ?? hash_hmac('sha512', $body, 'sk_test_secret'),
        ], $body);
    }

    /** Checkout, gateway success, webhook. Returns the now-successful payment. */
    protected function payInFull(Student $student): Payment
    {
        $payment = $this->checkout($student);
        $this->gateway->succeed($payment);
        $this->webhook($payment)->assertOk();

        return $payment->fresh();
    }
}
