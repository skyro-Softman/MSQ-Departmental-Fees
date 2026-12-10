<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Body;
use App\Models\Fee;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayments();
    }

    private function bodyAdmin(string $code): Admin
    {
        return Admin::create([
            'body_id' => Body::where('code', $code)->value('id'),
            'name' => "{$code} officer", 'email' => strtolower($code).'-officer@example.test',
            'password' => 'Passw0rd-long', 'role' => 'body',
        ]);
    }

    private function feeId(string $name): int
    {
        return Fee::where('name', $name)->value('id');
    }

    /** Two students paid in full, a third only started a checkout. */
    private function scenario(): array
    {
        $ada = $this->activatedStudent(['full_name' => 'Ada Obi', 'level' => 'ND I']);
        $bola = $this->activatedStudent(['full_name' => 'Bola Yusuf', 'level' => 'HND II']);
        $chi = $this->activatedStudent(['full_name' => 'Chi Eze', 'level' => 'ND I']);

        $this->payInFull($ada);
        $this->payInFull($bola);
        $this->checkout($chi);                       // pending only

        return [$ada, $bola, $chi];
    }

    private function fileOf($response): string
    {
        return file_get_contents($response->baseResponse->getFile()->getPathname());
    }

    // ----------------------------------------------------------------- scoping (BR-08, T-13)

    public function test_a_body_admin_sees_only_their_own_bodys_payments(): void
    {
        [$ada, $bola] = $this->scenario();

        $page = $this->actingAs($this->bodyAdmin('NACOS'), 'admin')->get('/admin/payments')->assertOk();

        $page->assertSee('Ada Obi')->assertSee('Bola Yusuf')
            ->assertSee('NACOS-0001')->assertSee('NACOS-0002')
            ->assertSee('₦2,000.00')                  // two students x N1,000
            ->assertDontSee('Journal (JASE)')
            ->assertDontSee('SOT fee')
            ->assertDontSee('JASE-0001')
            ->assertDontSee('SOT-0001')
            ->assertDontSee('Chi Eze');                // only a pending checkout, hidden by default
    }

    public function test_a_body_admin_cannot_reach_another_bodys_lines_by_choosing_its_fee(): void
    {
        $this->scenario();

        $this->actingAs($this->bodyAdmin('NACOS'), 'admin')
            ->get('/admin/payments?fee='.$this->feeId('Journal (JASE)'))
            ->assertOk()
            ->assertSee('No payments match these filters.')
            ->assertDontSee('JASE-0001');
    }

    public function test_the_super_admin_sees_everything_with_totals_per_fee(): void
    {
        $this->scenario();

        $this->actingAs($this->super, 'admin')->get('/admin/payments')->assertOk()
            ->assertSee('₦4,400.00')                  // 2 x N2,200
            ->assertSee('Totals per fee')
            ->assertSee('₦2,000.00')                  // NACOS
            ->assertSee('₦1,000.00')                  // SOT
            ->assertSee('₦1,400.00')                  // JASE
            ->assertSee('NACOS-0001')->assertSee('SOT-0001')->assertSee('JASE-0001');
    }

    public function test_every_record_shows_the_required_columns(): void   // FR-33
    {
        [$ada] = $this->scenario();
        $reference = \App\Models\Payment::where('student_id', $ada->id)->value('reference');

        $this->actingAs($this->super, 'admin')->get('/admin/payments?q=Ada')->assertOk()
            ->assertSee('Ada Obi')->assertSee($ada->reg_no)->assertSee('ND I')->assertSee('NACOS fee')
            ->assertSee('₦1,000.00')->assertSee('NACOS-0001')->assertSee($reference)->assertSee('Paid')
            ->assertSee('/admin/receipts/', false)
            ->assertSee('/v/', false);
    }

    public function test_guests_and_students_cannot_open_reports(): void
    {
        $student = $this->activatedStudent();

        foreach (['/admin/payments', '/admin/defaulters', '/admin/payments/export/csv', '/admin/defaulters/export/csv'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }

        $this->actingAs($student, 'student')->get('/admin/payments')->assertRedirect('/login');
    }

    // ----------------------------------------------------------------- filters (FR-31)

    public function test_filters_and_search_narrow_the_list(): void
    {
        $this->scenario();
        $admin = $this->actingAs($this->super, 'admin');

        $admin->get('/admin/payments?level=HND%20II')->assertSee('Bola Yusuf')->assertDontSee('Ada Obi');
        $admin->get('/admin/payments?q=bola')->assertSee('Bola Yusuf')->assertDontSee('Ada Obi');
        $admin->get('/admin/payments?q=NACOS-0001')->assertSee('Ada Obi')->assertDontSee('Bola Yusuf');
        $admin->get('/admin/payments?fee='.$this->feeId('SOT fee'))->assertSee('SOT-0001')->assertDontSee('NACOS-0001');
    }

    public function test_date_range_filters_by_payment_date(): void
    {
        $this->scenario();
        $admin = $this->actingAs($this->super, 'admin');

        $today = now()->format('Y-m-d');

        $admin->get("/admin/payments?from={$today}&to={$today}")->assertSee('Ada Obi');
        $admin->get('/admin/payments?from='.now()->addDay()->format('Y-m-d'))->assertSee('No payments match these filters.');
        $admin->get('/admin/payments?to='.now()->subDay()->format('Y-m-d'))->assertSee('No payments match these filters.');
    }

    public function test_bad_filters_are_rejected_not_executed(): void
    {
        $admin = $this->actingAs($this->super, 'admin');

        $admin->get('/admin/payments?from=not-a-date')->assertSessionHasErrors('from');
        $admin->get('/admin/payments?status=hacked')->assertSessionHasErrors('status');
        $admin->get('/admin/payments?level=ND%20IX')->assertSessionHasErrors('level');
        $admin->get('/admin/payments?from=2026-12-10&to=2026-12-01')->assertSessionHasErrors('to');
        $admin->get("/admin/payments?q=%27%20OR%201%3D1%20--")->assertOk();
    }

    public function test_pending_payments_are_listed_on_request_but_never_counted_as_collected(): void
    {
        [, , $chi] = $this->scenario();
        $admin = $this->actingAs($this->super, 'admin');

        $admin->get('/admin/payments?status=pending')->assertOk()
            ->assertSee('Chi Eze')->assertSee('Pending')->assertDontSee('Ada Obi');

        $admin->get('/admin/payments?status=all')->assertSee('Chi Eze')->assertSee('Ada Obi');

        // Collected stays N4,400 whichever status is on screen.
        $admin->get('/admin/payments?status=pending')->assertSee('₦4,400.00');
    }

    public function test_the_session_filter_separates_sessions(): void
    {
        $this->scenario();
        $other = \App\Models\AcademicSession::create(['name' => '2027/2028', 'is_active' => false]);

        $this->actingAs($this->super, 'admin')->get('/admin/payments?session='.$other->id)
            ->assertSee('No payments match these filters.');
    }

    // ----------------------------------------------------------------- exports (FR-34, T-17)

    public function test_csv_export_matches_the_filter_and_the_scope(): void
    {
        $this->scenario();

        $response = $this->actingAs($this->bodyAdmin('NACOS'), 'admin')->get('/admin/payments/export/csv?level=ND%20I');
        $response->assertOk();
        $csv = $this->fileOf($response);

        $this->assertStringContainsString('Name', explode("\n", $csv)[0]);
        $this->assertStringContainsString('Ada Obi', $csv);
        $this->assertStringContainsString('NACOS-0001', $csv);
        $this->assertStringNotContainsString('Bola Yusuf', $csv, 'level filter must apply to the export');
        $this->assertStringNotContainsString('Chi Eze', $csv, 'pending is hidden by default');
        $this->assertStringNotContainsString('JASE', $csv, 'a body admin never exports another body');
        $this->assertSame(1, substr_count($csv, 'NACOS-'), 'one data row');
    }

    public function test_super_admin_csv_export_has_every_row(): void
    {
        $this->scenario();

        $csv = $this->fileOf($this->actingAs($this->super, 'admin')->get('/admin/payments/export/csv'));

        $this->assertSame(6, substr_count($csv, 'FP-'), '2 students x 3 fees');
    }

    public function test_excel_and_pdf_exports_are_real_files(): void
    {
        $this->scenario();
        $admin = $this->actingAs($this->super, 'admin');

        $xlsx = $admin->get('/admin/payments/export/xlsx');
        $xlsx->assertOk();
        $this->assertStringStartsWith('PK', $this->fileOf($xlsx));

        $pdf = $admin->get('/admin/payments/export/pdf');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_unknown_export_formats_are_not_routes(): void
    {
        $this->actingAs($this->super, 'admin')->get('/admin/payments/export/exe')->assertNotFound();
    }

    public function test_spreadsheet_formulas_in_names_are_defused(): void
    {
        $evil = $this->activatedStudent(['full_name' => '=HYPERLINK("http://evil.test","click")']);
        $this->payInFull($evil);

        $csv = $this->fileOf($this->actingAs($this->super, 'admin')->get('/admin/payments/export/csv'));

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertStringNotContainsString('"=HYPERLINK', $csv);
    }

    public function test_exports_are_audited(): void
    {
        $this->scenario();

        $this->actingAs($this->super, 'admin')->get('/admin/payments/export/csv?level=ND%20I');

        $log = AuditLog::where('action', 'report_export')->firstOrFail();
        $this->assertSame('payments', $log->details['report']);
        $this->assertSame('csv', $log->details['format']);
        $this->assertSame(3, $log->details['rows']);    // Ada's three fees
        $this->assertSame($this->super->id, $log->admin_id);
    }

    // ----------------------------------------------------------------- defaulters (FR-35)

    public function test_defaulters_are_active_students_without_a_successful_payment(): void
    {
        [$ada, $bola, $chi] = $this->scenario();
        $inactive = $this->activatedStudent(['full_name' => 'Dayo Gone', 'is_active' => false]);
        $never = $this->activatedStudent(['full_name' => 'Efe Never']);

        $this->actingAs($this->super, 'admin')
            ->get('/admin/defaulters?fee='.$this->feeId('NACOS fee'))
            ->assertOk()
            ->assertSee('Chi Eze')          // only started a checkout
            ->assertSee('Efe Never')        // never paid
            ->assertDontSee('Ada Obi')
            ->assertDontSee('Bola Yusuf')
            ->assertDontSee('Dayo Gone');   // deactivated
    }

    public function test_defaulters_are_per_fee(): void
    {
        $ada = $this->activatedStudent(['full_name' => 'Ada Obi']);
        \App\Models\Fee::where('name', 'SOT fee')->update(['is_active' => false]);
        $this->payInFull($ada);                         // NACOS + JASE only

        $admin = $this->actingAs($this->super, 'admin');
        $admin->get('/admin/defaulters?fee='.$this->feeId('SOT fee'))->assertSee('Ada Obi');
        $admin->get('/admin/defaulters?fee='.$this->feeId('NACOS fee'))->assertDontSee('Ada Obi');
    }

    public function test_defaulters_filters_by_level_and_search(): void
    {
        $this->activatedStudent(['full_name' => 'Ngozi Nd', 'level' => 'ND I']);
        $this->activatedStudent(['full_name' => 'Hassan Hnd', 'level' => 'HND II']);

        $admin = $this->actingAs($this->super, 'admin');
        $admin->get('/admin/defaulters?level=HND%20II')->assertSee('Hassan Hnd')->assertDontSee('Ngozi Nd');
        $admin->get('/admin/defaulters?q=ngozi')->assertSee('Ngozi Nd')->assertDontSee('Hassan Hnd');
    }

    public function test_a_body_admin_can_only_pick_their_own_bodys_fee(): void
    {
        $this->activatedStudent();
        $officer = $this->bodyAdmin('JASE');

        $this->actingAs($officer, 'admin')->get('/admin/defaulters')->assertOk()->assertSee('Journal (JASE)');
        $this->actingAs($officer, 'admin')->get('/admin/defaulters?fee='.$this->feeId('NACOS fee'))->assertNotFound();
        $this->actingAs($officer, 'admin')->get('/admin/defaulters/export/csv?fee='.$this->feeId('NACOS fee'))->assertNotFound();
    }

    public function test_contact_details_are_for_the_super_admin_only(): void
    {
        $student = $this->activatedStudent(['full_name' => 'Ngozi Nd']);

        $this->actingAs($this->super, 'admin')->get('/admin/defaulters')
            ->assertSee($student->phone)->assertSee($student->email);

        $this->actingAs($this->bodyAdmin('NACOS'), 'admin')->get('/admin/defaulters')
            ->assertSee('Ngozi Nd')
            ->assertDontSee($student->phone)
            ->assertDontSee($student->email);
    }

    public function test_defaulters_export(): void
    {
        $student = $this->activatedStudent(['full_name' => 'Ngozi Nd']);

        $csv = $this->fileOf($this->actingAs($this->bodyAdmin('NACOS'), 'admin')->get('/admin/defaulters/export/csv'));
        $this->assertStringContainsString('Ngozi Nd', $csv);
        $this->assertStringNotContainsString($student->phone, $csv, 'phone is not exported to a body admin');

        $superCsv = $this->fileOf($this->actingAs($this->super, 'admin')->get('/admin/defaulters/export/csv'));
        $this->assertStringContainsString($student->phone, $superCsv);

        $pdf = $this->actingAs($this->super, 'admin')->get('/admin/defaulters/export/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_the_not_yet_paid_card_matches_the_defaulters_list(): void
    {
        $this->scenario();                                       // Chi (pending) is the only one in the list
        $this->activatedStudent(['full_name' => 'Efe Never']);

        $page = $this->actingAs($this->bodyAdmin('NACOS'), 'admin')->get('/admin/payments');

        $page->assertSee('Not yet paid (NACOS fee)');
        $this->assertSame(2, $page->viewData('unpaid')['count']);
    }

    // ----------------------------------------------------------------- dashboards

    public function test_a_body_admin_dashboard_shows_only_their_fee_and_real_numbers(): void
    {
        $this->scenario();

        $this->actingAs($this->bodyAdmin('JASE'), 'admin')->get('/admin')
            ->assertOk()
            ->assertSee('Journal (JASE)')
            ->assertSee('₦1,400.00')
            ->assertDontSee('NACOS fee')
            ->assertDontSee('SOT fee')
            ->assertDontSee('arrive with milestone');
    }

    public function test_the_super_admin_dashboard_shows_every_fee(): void
    {
        $this->scenario();

        $this->actingAs($this->super, 'admin')->get('/admin')
            ->assertOk()
            ->assertSee('NACOS fee')->assertSee('SOT fee')->assertSee('Journal (JASE)')
            ->assertSee('₦2,000.00');
    }
}
