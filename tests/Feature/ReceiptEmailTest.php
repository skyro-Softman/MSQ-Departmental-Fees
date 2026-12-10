<?php

namespace Tests\Feature;

use App\Events\PaymentConfirmed;
use App\Mail\ReceiptsIssued;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

class ReceiptEmailTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpPayments();
    }

    public function test_nothing_is_emailed_unless_the_switch_is_on(): void
    {
        Mail::fake();

        $payment = $this->payInFull($this->activatedStudent());
        event(new PaymentConfirmed($payment->id));

        Mail::assertNothingSent();
    }

    public function test_when_on_the_student_gets_one_email_with_all_three_pdfs(): void
    {
        config(['fees.email_receipts' => true]);
        Mail::fake();

        $student = $this->activatedStudent();
        $payment = $this->payInFull($student);
        event(new PaymentConfirmed($payment->id));

        Mail::assertSent(ReceiptsIssued::class, fn (ReceiptsIssued $mail) => $mail->hasTo($student->email)
            && count($mail->attachments()) === 3);
    }

    public function test_the_email_lists_the_receipts_but_not_the_gateway_charge(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->payInFull($student);

        $html = (new ReceiptsIssued($payment->id))->render();

        foreach (['NACOS-0001', 'SOT-0001', 'JASE-0001', $student->full_name, '₦1,000.00'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('33.51', $html);
        $this->assertStringNotContainsString($payment->reference, $html);
    }

    public function test_a_mail_failure_never_breaks_the_payment(): void
    {
        config(['fees.email_receipts' => true, 'mail.default' => 'failing-test-mailer', 'mail.mailers.failing-test-mailer' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);

        $payment = $this->payInFull($this->activatedStudent());   // webhook path fires the event

        $this->assertSame('successful', $payment->fresh()->status);
        $this->assertSame(3, \App\Models\Receipt::count());
    }
}
