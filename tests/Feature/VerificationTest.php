<?php

namespace Tests\Feature;

use App\Models\Receipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

class VerificationTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayments();
    }

    public function test_a_genuine_qr_link_shows_the_limited_details(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->payInFull($student);
        $receipt = Receipt::whereHas('body', fn ($q) => $q->where('code', 'NACOS'))->firstOrFail();

        $this->get("/v/{$receipt->verify_token}")
            ->assertOk()
            ->assertSee('Genuine receipt')
            ->assertSee('NACOS-0001')
            ->assertSee($student->full_name)
            ->assertSee($student->reg_no)
            ->assertSee('NACOS fee')
            ->assertSee('₦1,000.00')
            ->assertSee('2026/2027')
            ->assertDontSee($student->email)
            ->assertDontSee($student->phone)
            ->assertDontSee($payment->reference)
            ->assertDontSee('33.51');
    }

    public function test_an_unknown_or_altered_token_gets_a_generic_not_found(): void   // T-15
    {
        $this->payInFull($this->activatedStudent());
        $token = Receipt::firstOrFail()->verify_token;

        $altered = (strtolower($token[0]) === 'x' ? 'y' : 'x').substr($token, 1);

        foreach ([$altered, str_repeat('a', 32), 'short', str_repeat('z', 64), 'NACOS-0001'] as $bad) {
            $this->get("/v/{$bad}")
                ->assertNotFound()
                ->assertSee('Receipt not found')
                ->assertSee('may be forged');
        }
    }

    public function test_a_typed_code_confirms_the_receipt_without_naming_the_student(): void
    {
        $student = $this->activatedStudent();
        $this->payInFull($student);

        $this->post('/verify', ['code' => ' nacos-0001 '])
            ->assertOk()
            ->assertSee('Genuine receipt')
            ->assertSee('NACOS-0001')
            ->assertSee('₦1,000.00')
            ->assertDontSee($student->full_name)
            ->assertDontSee($student->reg_no)
            ->assertDontSee($student->email);
    }

    public function test_wrong_typed_codes_all_get_the_same_generic_message(): void
    {
        $this->payInFull($this->activatedStudent());

        foreach (['NACOS-0999', 'FAKE-0001', '', 'not a code', "NACOS-0001' OR 1=1"] as $bad) {
            $this->post('/verify', ['code' => $bad])
                ->assertNotFound()
                ->assertSee('Receipt not found');
        }
    }

    public function test_the_verify_form_is_public(): void
    {
        $this->get('/verify')->assertOk()->assertSee('Verify a receipt');
    }

    public function test_verification_changes_nothing(): void
    {
        $this->payInFull($this->activatedStudent());
        $before = Receipt::orderBy('id')->get()->map->only(['id', 'receipt_no', 'verify_token', 'pdf_path'])->all();
        $token = Receipt::firstOrFail()->verify_token;

        $this->get("/v/{$token}");
        $this->post('/verify', ['code' => 'NACOS-0001']);

        $after = Receipt::orderBy('id')->get()->map->only(['id', 'receipt_no', 'verify_token', 'pdf_path'])->all();
        $this->assertSame($before, $after, 'verifying must not create or alter anything');
    }

    public function test_lookups_are_rate_limited(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->get('/v/'.str_repeat('a', 32))->assertNotFound();
        }

        $this->get('/v/'.str_repeat('a', 32))->assertStatus(429);
    }
}
