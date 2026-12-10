<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Receipt;
use App\Models\Body;
use App\Services\ReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

/**
 * Keeps the build looking like the SRS mock-ups (section 7): the software name, the colour palette
 * sampled from the PDF, and the screen structure of Figures 9 to 15.
 */
class BlueprintStyleTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayments();
    }

    private function officer(string $code): Admin
    {
        return Admin::create([
            'body_id' => Body::where('code', $code)->value('id'),
            'name' => "{$code} officer", 'email' => strtolower($code).'-style@example.test',
            'password' => 'Passw0rd-long', 'role' => 'body',
        ]);
    }

    // ----------------------------------------------------------------- name

    public function test_the_software_is_called_the_departmental_fee_payment_portal(): void
    {
        foreach (['/login', '/verify', '/privacy', '/activate'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('Departmental Fee Payment Portal', $html, $url);
            $this->assertStringNotContainsString('Fees Portal', $html, $url);
        }
    }

    public function test_the_admin_sidebar_carries_the_name_too(): void
    {
        $this->actingAs($this->super, 'admin')->get('/admin')->assertOk()->assertSee('Departmental Fee Payment Portal');
    }

    // ----------------------------------------------------------------- palette (Figures 9 to 12)

    public function test_the_page_palette_is_the_one_in_the_mock_ups(): void
    {
        $html = $this->get('/login')->getContent();

        foreach ([
            '#1f3a5f' => 'navy: buttons, sidebar, table headers',
            '#0f766e' => 'teal: links, headings, active menu item',
            '#15803d' => 'green: Pay button, PAID',
            '#dcfce7' => 'light green: paid badge',
            '#fef3c7' => 'light amber: unpaid badge',
            '#b45309' => 'amber: unpaid text',
            '#b91c1c' => 'red: errors',
            '#fee2e2' => 'light red: error rows',
        ] as $hex => $use) {
            $this->assertStringContainsString($hex, $html, "missing {$hex} ({$use})");
        }
    }

    // ----------------------------------------------------------------- student screens (Figure 9)

    public function test_the_login_screen_has_the_blueprint_structure(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('CS')
            ->assertSee('Dept. of Computer Science')
            ->assertSee('Registration number')
            ->assertSee('Log in')
            ->assertSee('First time? Activate account')
            ->assertSee('Forgot password?')
            ->assertSee('Verify a receipt');
    }

    public function test_the_student_dashboard_has_the_hero_cards_and_bottom_tabs(): void
    {
        $student = $this->activatedStudent(['full_name' => 'Amina Yusuf Bello', 'level' => 'HND II']);

        $page = $this->actingAs($student, 'student')->get('/dashboard')->assertOk();

        $page->assertSee('Hello, Amina')
            ->assertSee('HND II · Computer Science')
            ->assertSee('Session 2026/2027')
            ->assertSee('NACOS fee')->assertSee('₦1,000')
            ->assertSee('Unpaid')
            ->assertSee('Pay now')
            ->assertSee('class="tabs"', false)
            ->assertSee('Home')->assertSee('Receipts')->assertSee('Account');
    }

    public function test_a_paid_fee_shows_the_paid_badge_and_a_receipt_button(): void
    {
        $student = $this->activatedStudent();
        $this->payInFull($student);

        $this->actingAs($student, 'student')->get('/dashboard')->assertOk()
            ->assertSee('Paid ✓')
            ->assertSee('Receipt PDF')
            ->assertDontSee('Pay now');
    }

    public function test_the_checkout_summary_matches_the_confirm_payment_screen(): void
    {
        $student = $this->activatedStudent();

        $this->actingAs($student, 'student')->get('/checkout')->assertOk()
            ->assertSee('Confirm payment')
            ->assertSee('Session')->assertSee('2026/2027')
            ->assertSee('Fee amount')->assertSee('₦2,200.00')
            ->assertSee('Gateway charge')->assertSee('₦33.51')
            ->assertSee('Total to pay')->assertSee('₦2,233.51')
            ->assertSee('The gateway charge is added to cover payment processing.')
            ->assertSee('Pay ₦2,233.51')
            ->assertSee('Secured checkout by Paystack')
            ->assertSee('Cancel');
    }

    public function test_the_result_screen_has_the_tick_receipt_qr_and_both_buttons(): void
    {
        $student = $this->activatedStudent();
        $payment = $this->payInFull($student);

        $this->actingAs($student, 'student')->get('/payment/callback?reference='.$payment->reference)->assertOk()
            ->assertSee('Payment successful')
            ->assertSee('Receipt no. NACOS-0001')
            ->assertSee('Scan to verify')
            ->assertSee('data:image/svg+xml;base64,', false)
            ->assertSee('Download receipt (PDF)')
            ->assertSee('Back to dashboard');
    }

    // ----------------------------------------------------------------- verification (Figure 12)

    public function test_the_verification_screens_show_the_green_and_red_verdicts(): void
    {
        $this->payInFull($this->activatedStudent());
        $token = Receipt::firstOrFail()->verify_token;

        $this->get("/v/{$token}")->assertOk()
            ->assertSee('class="verdict ok"', false)
            ->assertSee('Genuine receipt')
            ->assertSee('Receipt no.')->assertSee('Issued by')->assertSee('Paid by')->assertSee('Reg. no.')
            ->assertSee('Fee')->assertSee('Amount')->assertSee('Session')->assertSee('Date');

        $this->get('/v/'.str_repeat('a', 32))->assertNotFound()
            ->assertSee('class="verdict bad"', false)
            ->assertSee('Receipt not found')
            ->assertSee('Enter receipt code');
    }

    // ----------------------------------------------------------------- admin screens (Figures 10 and 11)

    public function test_the_admin_has_the_navy_sidebar_with_the_active_item_marked(): void
    {
        $page = $this->actingAs($this->super, 'admin')->get('/admin/payments')->assertOk();

        $page->assertSee('class="sidebar"', false)
            ->assertSee('Dashboard')->assertSee('Payments')->assertSee('Defaulters')
            ->assertSee('Import students')->assertSee('Students')->assertSee('Sessions')->assertSee('Admins')->assertSee('Audit log')->assertSee('Account')
            ->assertSee('class="active">Payments</a>', false);
    }

    public function test_a_body_admin_sidebar_has_no_super_admin_items(): void
    {
        $this->actingAs($this->officer('NACOS'), 'admin')->get('/admin/payments')->assertOk()
            ->assertSee('Payments')->assertSee('Defaulters')
            ->assertDontSee('Import students')->assertDontSee('Audit log')->assertDontSee('Admins');
    }

    public function test_the_payments_screen_title_and_status_pills_follow_figure_10(): void
    {
        $this->payInFull($this->activatedStudent());

        $this->actingAs($this->officer('NACOS'), 'admin')->get('/admin/payments')->assertOk()
            ->assertSee('Payments: NACOS fee · session 2026/2027')
            ->assertSee('Total collected')->assertSee('Students paid')->assertSee('Not yet paid')
            ->assertSee('Export Excel')->assertSee('Export PDF')
            ->assertSee('class="badge paid">Paid</span>', false);
    }

    public function test_the_import_screen_has_the_dropzone_pills_and_green_button(): void
    {
        $csv = "reg_no,full_name,level,phone\nCST/ND/26/0001,Ibrahim Musa,ND I,08031111111\nCST/ND/26/0002,Blessing Eze,ND I,08032222222\nCST/ND/26/0002,Blessing Eze,ND I,08032222222\nCST/HND/25/0031,Sadiq Bello,,08033333333\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('students_2026.csv', $csv);

        $this->actingAs($this->super, 'admin')->get('/admin/students/import')->assertOk()
            ->assertSee('Drop a CSV / XLSX file here, or browse')
            ->assertSee('Required columns: reg_no, full_name, level, phone');

        $this->actingAs($this->super, 'admin')->post('/admin/students/import', ['file' => $file])->assertOk()
            ->assertSee('class="pill-ok">2 valid</span>', false)
            ->assertSee('class="pill-bad">2 errors</span>', false)
            ->assertSee('File: students_2026.csv')
            ->assertSee('✓ valid')
            ->assertSee('✗ Duplicate reg. no. in file')
            ->assertSee('✗ Level is missing')
            ->assertSee('class="row-bad"', false)
            ->assertSee('Import 2 valid rows')
            ->assertSee('Download error report')
            ->assertSee('Existing students are never overwritten silently.');
    }

    // ----------------------------------------------------------------- receipts (Figures 13 to 15)

    public function test_each_receipt_uses_its_bodys_colour_and_layout(): void
    {
        $this->payInFull($this->activatedStudent());
        $service = app(ReceiptService::class);

        $nacos = $service->html(Receipt::whereHas('body', fn ($q) => $q->where('code', 'NACOS'))->first());
        $sot = $service->html(Receipt::whereHas('body', fn ($q) => $q->where('code', 'SOT'))->first());
        $jase = $service->html(Receipt::whereHas('body', fn ($q) => $q->where('code', 'JASE'))->first());

        // colours sampled from the PDF: NACOS blue, SOT magenta, JASE navy, number red, stamp green, ink
        $this->assertStringContainsString('#1e88e5', $nacos);
        $this->assertStringContainsString('#c2185b', $sot);
        $this->assertStringContainsString('#1a237e', $jase);
        foreach ([$nacos, $sot, $jase] as $html) {
            $this->assertStringContainsString('#b91c1c', $html, 'receipt number is red');
            $this->assertStringContainsString('#15803d', $html, 'PAID stamp is green');
            $this->assertStringContainsString('#1e2a78', $html, 'filled-in text is blue ink');
        }

        // NACOS: heading in capitals, two signatures, naira square then the amount
        $this->assertStringContainsString('Fin. Sec. Sign', $nacos);
        $this->assertStringContainsString('President Sign', $nacos);
        $this->assertStringNotContainsString('class="sym">K<', $nacos);

        // SOT: capitals, naira square, amount, K square, a single signature, no body-code colour of NACOS
        $this->assertStringContainsString('class="sym">K</td>', $sot);
        $this->assertStringContainsString('Authorized Signatory', $sot);
        $this->assertStringNotContainsString('President Sign', $sot);
        $this->assertStringNotContainsString('#1e88e5', $sot);

        // JASE: dark title-case heading, publication office on the left, a "Total" box, no Advance or Balance
        $this->assertStringContainsString('Publication Office:', $jase);
        $this->assertStringContainsString('class="tot"', $jase);
        $this->assertStringNotContainsString('Advance', $jase);
        $this->assertStringNotContainsString('Balance', $jase);
    }

    public function test_the_receipt_numbers_and_dates_read_like_the_blueprint(): void
    {
        $this->payInFull($this->activatedStudent());

        $nacos = app(ReceiptService::class)->html(Receipt::whereHas('body', fn ($q) => $q->where('code', 'NACOS'))->first());

        $this->assertMatchesRegularExpression('/No\. NACOS-0001/', $nacos);
        $this->assertMatchesRegularExpression('/\d{2}-\d{2}-\d{4}/', $nacos, 'dd-mm-yyyy');
        $this->assertStringContainsString('Received from:', $nacos);
        $this->assertStringContainsString('The sum of:', $nacos);
        $this->assertStringContainsString('Being payment for:', $nacos);
    }
}
