<?php

namespace Tests\Feature;

use App\Events\PaymentConfirmed;
use App\Models\Admin;
use App\Models\Body;
use App\Models\Receipt;
use App\Services\ReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

class ReceiptTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpPayments();
    }

    private function receipt(string $code, $payment): Receipt
    {
        return Receipt::whereHas('body', fn ($q) => $q->where('code', $code))
            ->whereHas('item', fn ($q) => $q->where('payment_id', $payment->id))
            ->firstOrFail();
    }

    // ----------------------------------------------------------------- templates (FR-22, FR-23, FR-25)

    public function test_each_body_has_its_own_template_with_the_paper_receipts_wording(): void
    {
        $student = $this->activatedStudent(['level' => 'HND II']);
        $payment = $this->payInFull($student);
        $service = app(ReceiptService::class);

        $nacos = $service->html($this->receipt('NACOS', $payment));
        foreach (['CASH RECEIPT', 'No. NACOS-0001', 'One Thousand Naira Only', '1,000 : 00', 'Fin. Sec. Sign', 'President Sign', 'Level:', 'NACOS fee (2026/2027 session)', '#1e88e5'] as $needle) {
            $this->assertStringContainsString($needle, $nacos, "NACOS: {$needle}");
        }

        $sot = $service->html($this->receipt('SOT', $payment));
        foreach (['PAYMENT RECEIPT', 'No. SOT-0001', 'Five Hundred Naira Only', '500 : 00', 'Authorized Signatory', 'Level/Department:', 'HND II Computer Science', '#c2185b'] as $needle) {
            $this->assertStringContainsString($needle, $sot, "SOT: {$needle}");
        }

        $jase = $service->html($this->receipt('JASE', $payment));
        foreach (['CASH RECEIPT', 'No. JASE-0001', 'Seven Hundred Naira Only', '₦ 700 : 00 K', 'Total', 'Paid in full (no advance or balance)', e("Receiver's Sign."), 'A PUBLICATION OF THE SCHOOL OF TECHNOLOGY', 'Publication Office:', 'JASE (journal fee, 2026/2027)', '#1a237e'] as $needle) {
            $this->assertStringContainsString($needle, $jase, "JASE: {$needle}");
        }
    }

    public function test_every_receipt_carries_the_required_fields(): void
    {
        $student = $this->activatedStudent(['level' => 'ND II']);
        $payment = $this->payInFull($student);

        foreach (Receipt::all() as $receipt) {
            $html = app(ReceiptService::class)->html($receipt);

            foreach ([$receipt->receipt_code, $student->full_name, $student->reg_no, 'ND II', '2026/2027', 'Received from', 'Scan to verify', 'PAID'] as $needle) {
                $this->assertStringContainsString($needle, $html, "{$receipt->receipt_code}: {$needle}");
            }

            $this->assertStringContainsStringIgnoringCase('being payment for', $html, "{$receipt->receipt_code}: purpose line");
        }
    }

    public function test_the_gateway_charge_and_reference_are_never_printed(): void
    {
        $payment = $this->payInFull($this->activatedStudent());

        foreach (Receipt::all() as $receipt) {
            $html = app(ReceiptService::class)->html($receipt);

            $this->assertStringNotContainsString('33.51', $html);
            $this->assertStringNotContainsString('2,233', $html);
            $this->assertStringNotContainsString($payment->reference, $html);
        }
    }

    public function test_the_qr_code_points_at_the_public_verification_page(): void
    {
        $this->payInFull($this->activatedStudent());
        $receipt = Receipt::firstOrFail();

        $data = app(ReceiptService::class)->data($receipt);

        $this->assertSame(url("/v/{$receipt->verify_token}"), $data['verifyUrl']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $data['qr']);
        $this->assertStringContainsString('<svg', base64_decode(substr($data['qr'], strlen('data:image/svg+xml;base64,'))));
    }

    public function test_pdfs_render_for_all_three_bodies(): void
    {
        $this->payInFull($this->activatedStudent());

        foreach (Receipt::all() as $receipt) {
            $pdf = app(ReceiptService::class)->render($receipt);

            $this->assertStringStartsWith('%PDF', $pdf, $receipt->receipt_code);
            $this->assertGreaterThan(1000, strlen($pdf));
        }
    }

    // ----------------------------------------------------------------- generation

    public function test_confirming_a_payment_builds_the_pdfs(): void
    {
        $payment = $this->payInFull($this->activatedStudent());

        // The listener runs when the event fires; fire it explicitly so the test does not depend on
        // how the test transaction treats after-commit callbacks.
        event(new PaymentConfirmed($payment->id));

        foreach (Receipt::all() as $receipt) {
            $this->assertNotNull($receipt->fresh()->pdf_path);
            Storage::disk('local')->assertExists($receipt->fresh()->pdf_path);
        }
    }

    // ----------------------------------------------------------------- student downloads (FR-26)

    public function test_a_student_downloads_their_own_receipt_as_a_pdf(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->payInFull($student);
        $receipt = $this->receipt('NACOS', $payment);

        $response = $this->actingAs($student, 'student')->get("/receipts/{$receipt->id}/download");

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
        $this->assertStringContainsString('NACOS-0001.pdf', $response->headers->get('content-disposition'));
    }

    public function test_a_second_download_is_byte_for_byte_identical(): void
    {
        $student = $this->activatedStudent();
        $receipt = $this->receipt('JASE', $this->payInFull($student));

        $first = $this->actingAs($student, 'student')->get("/receipts/{$receipt->id}/download")->streamedContent();
        $second = $this->actingAs($student, 'student')->get("/receipts/{$receipt->id}/download")->streamedContent();

        $this->assertSame($first, $second);
    }

    public function test_a_lost_pdf_file_is_rebuilt_on_demand(): void
    {
        $student = $this->activatedStudent();
        $receipt = $this->receipt('SOT', $this->payInFull($student));

        $this->actingAs($student, 'student')->get("/receipts/{$receipt->id}/download")->assertOk();
        Storage::disk('local')->delete($receipt->fresh()->pdf_path);

        $again = $this->actingAs($student, 'student')->get("/receipts/{$receipt->id}/download");

        $again->assertOk();
        $this->assertStringStartsWith('%PDF', $again->streamedContent());
        Storage::disk('local')->assertExists($receipt->fresh()->pdf_path);
    }

    public function test_a_student_cannot_download_someone_elses_receipt(): void   // T-14
    {
        $owner = $this->activatedStudent();
        $other = $this->activatedStudent();
        $receipt = $this->receipt('NACOS', $this->payInFull($owner));

        $this->actingAs($other, 'student')->get("/receipts/{$receipt->id}/download")->assertNotFound();
    }

    public function test_guests_cannot_download(): void
    {
        $receipt = $this->receipt('NACOS', $this->payInFull($this->activatedStudent()));

        // The checkout helper logged the student in. Log them out so this request really is a guest.
        auth('student')->logout();

        $this->get("/receipts/{$receipt->id}/download")->assertRedirect('/login');
    }

    public function test_the_receipts_page_lists_only_my_receipts(): void
    {
        $me = $this->activatedStudent();
        $other = $this->activatedStudent();
        $this->payInFull($me);
        $this->payInFull($other);

        $this->actingAs($me, 'student')->get('/receipts')
            ->assertOk()
            ->assertSee('NACOS-0001')
            ->assertSee('SOT-0001')
            ->assertSee('JASE-0001')
            ->assertDontSee('NACOS-0002');
    }

    public function test_the_payment_result_page_offers_the_downloads(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->payInFull($student);

        $this->actingAs($student, 'student')->get('/payment/callback?reference='.$payment->reference)
            ->assertOk()
            ->assertSee('Download receipt (PDF)');
    }

    // ----------------------------------------------------------------- admin scope (BR-08)

    public function test_a_body_admin_downloads_only_their_own_bodys_receipts(): void   // T-13
    {
        $payment = $this->payInFull($this->activatedStudent());
        $nacos = $this->receipt('NACOS', $payment);
        $jase = $this->receipt('JASE', $payment);

        $officer = Admin::create([
            'body_id' => Body::where('code', 'NACOS')->value('id'), 'name' => 'NACOS officer',
            'email' => 'nacos-officer@example.test', 'password' => 'Passw0rd-long', 'role' => 'body',
        ]);

        $this->actingAs($officer, 'admin')->get("/admin/receipts/{$nacos->id}/download")->assertOk();
        $this->actingAs($officer, 'admin')->get("/admin/receipts/{$jase->id}/download")->assertNotFound();
        $this->actingAs($this->super, 'admin')->get("/admin/receipts/{$jase->id}/download")->assertOk();
    }
}
