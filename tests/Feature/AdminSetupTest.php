<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Body;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSetupTest extends TestCase
{
    use RefreshDatabase;

    private Admin $super;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->super = Admin::where('role', 'super')->firstOrFail();
    }

    private function bodyAdmin(string $code = 'NACOS', array $o = []): Admin
    {
        return Admin::create(array_merge([
            'body_id' => Body::where('code', $code)->value('id'),
            'name' => "{$code} Officer", 'email' => strtolower($code).'@example.test',
            'password' => 'Passw0rd-long', 'role' => 'body',
        ], $o));
    }

    private function student(array $o = []): Student
    {
        return Student::create(array_merge([
            'reg_no' => 'CST/HND/24/0102', 'full_name' => 'Amina Yusuf Bello',
            'level' => 'HND II', 'phone' => '08031234567',
        ], $o));
    }

    /** One checkout covering two bodies, as M4 will create them. */
    private function checkoutWithTwoBodies(): array
    {
        $student = $this->student();
        $session = AcademicSession::active();
        $nacos = Fee::where('name', 'NACOS fee')->firstOrFail();
        $jase = Fee::where('name', 'Journal (JASE)')->firstOrFail();

        $payment = Payment::create([
            'student_id' => $student->id, 'session_id' => $session->id, 'reference' => 'REF-1',
            'fee_amount_kobo' => 170000, 'gateway_charge_kobo' => 2000, 'total_kobo' => 172000,
            'status' => 'pending', 'pending_key' => "{$student->id}-{$session->id}",
        ]);

        $a = PaymentItem::create(['payment_id' => $payment->id, 'fee_id' => $nacos->id, 'body_id' => $nacos->body_id, 'amount_kobo' => 100000]);
        $b = PaymentItem::create(['payment_id' => $payment->id, 'fee_id' => $jase->id, 'body_id' => $jase->body_id, 'amount_kobo' => 70000]);

        return [$a, $b, $nacos];
    }

    // ----------------------------------------------------------------- sessions (FR-09)

    public function test_exactly_one_session_is_active_after_switching(): void
    {
        $this->actingAs($this->super, 'admin')->post('/admin/sessions', ['name' => '2027/2028'])->assertSessionHasNoErrors();
        $next = AcademicSession::where('name', '2027/2028')->firstOrFail();
        $this->assertFalse($next->is_active, 'a new session does not steal the active flag');

        $this->actingAs($this->super, 'admin')->post("/admin/sessions/{$next->id}/activate")->assertRedirect();

        $this->assertSame(1, AcademicSession::where('is_active', true)->count());
        $this->assertSame('2027/2028', AcademicSession::active()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'session_activated']);
    }

    public function test_session_names_must_be_consecutive_years(): void
    {
        $this->actingAs($this->super, 'admin')->post('/admin/sessions', ['name' => '2026/2028'])->assertSessionHasErrors('name');
        $this->actingAs($this->super, 'admin')->post('/admin/sessions', ['name' => '2026-2027'])->assertSessionHasErrors('name');
        $this->actingAs($this->super, 'admin')->post('/admin/sessions', ['name' => '2026/2027'])->assertSessionHasErrors('name'); // already seeded
    }

    // ----------------------------------------------------------------- fees (FR-10, FR-11, T-16)

    public function test_changing_a_fee_leaves_issued_amounts_untouched_and_is_audited(): void
    {
        [$item, , $nacos] = $this->checkoutWithTwoBodies();

        $this->actingAs($this->super, 'admin')
            ->put("/admin/fees/{$nacos->id}", ['name' => 'NACOS fee', 'amount' => '1,500', 'is_active' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(150000, $nacos->fresh()->amount_kobo);
        $this->assertSame(100000, $item->fresh()->amount_kobo, 'the snapshot on the payment item must not change');

        $log = AuditLog::where('action', 'fee_updated')->firstOrFail();
        $this->assertSame(100000, $log->details['before']['amount_kobo']);
        $this->assertSame(150000, $log->details['after']['amount_kobo']);
    }

    public function test_bad_amounts_are_rejected(): void
    {
        $fee = Fee::firstOrFail();

        foreach (['abc', '0', '0.50', '10.999', '-100', ''] as $bad) {
            $this->actingAs($this->super, 'admin')
                ->put("/admin/fees/{$fee->id}", ['name' => $fee->name, 'amount' => $bad, 'is_active' => '1'])
                ->assertSessionHasErrors('amount');
        }

        $this->assertSame(100000, Fee::where('name', 'NACOS fee')->value('amount_kobo'));
    }

    public function test_unticked_checkbox_deactivates_a_fee(): void
    {
        $fee = Fee::where('name', 'SOT fee')->firstOrFail();

        $this->actingAs($this->super, 'admin')
            ->put("/admin/fees/{$fee->id}", ['name' => 'SOT fee', 'amount' => '500']);

        $this->assertFalse($fee->fresh()->is_active);
    }

    public function test_body_details_save_but_prefix_and_counter_are_protected(): void
    {
        $body = Body::where('code', 'NACOS')->firstOrFail();

        $this->actingAs($this->super, 'admin')->put("/admin/bodies/{$body->id}", [
            'name' => $body->name, 'gateway_subaccount' => 'ACCT_abc123',
            'signatory_name' => 'A. Officer',
            'receipt_prefix' => 'HACKED', 'last_receipt_no' => 9999,
        ])->assertSessionHasNoErrors();

        $body->refresh();
        $this->assertSame('ACCT_abc123', $body->gateway_subaccount);
        $this->assertSame('NACOS', $body->receipt_prefix);
        $this->assertSame(0, $body->last_receipt_no);
    }

    // ----------------------------------------------------------------- admin accounts (FR-07)

    public function test_super_admin_creates_a_body_admin_who_can_log_in(): void
    {
        $nacos = Body::where('code', 'NACOS')->firstOrFail();

        $this->actingAs($this->super, 'admin')->post('/admin/accounts', [
            'name' => 'Fin Sec', 'email' => 'Finsec@Example.test', 'body_id' => $nacos->id,
            'password' => 'a-long-start-pass',
        ])->assertSessionHasNoErrors();

        $account = Admin::where('email', 'finsec@example.test')->firstOrFail();
        $this->assertSame('body', $account->role);
        $this->assertSame($nacos->id, $account->body_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin_created']);

        auth('admin')->logout();
        $this->post('/login', ['login' => 'finsec@example.test', 'password' => 'a-long-start-pass'])
            ->assertRedirect('/admin');
    }

    public function test_short_passwords_and_duplicate_emails_are_rejected(): void
    {
        $nacos = Body::where('code', 'NACOS')->firstOrFail();

        $this->actingAs($this->super, 'admin')->post('/admin/accounts', [
            'name' => 'X', 'email' => 'x@example.test', 'body_id' => $nacos->id, 'password' => 'short',
        ])->assertSessionHasErrors('password');

        $this->actingAs($this->super, 'admin')->post('/admin/accounts', [
            'name' => 'X', 'email' => $this->super->email, 'body_id' => $nacos->id, 'password' => 'long-enough-pass',
        ])->assertSessionHasErrors('email');
    }

    public function test_deactivating_an_admin_ends_their_session(): void
    {
        $officer = $this->bodyAdmin();

        $this->actingAs($officer, 'admin')->get('/admin')->assertOk();

        $this->actingAs($this->super, 'admin')->post("/admin/accounts/{$officer->id}/toggle");
        $this->assertFalse($officer->fresh()->is_active);

        $this->actingAs($officer->fresh(), 'admin')->get('/admin')->assertRedirect('/login');
    }

    public function test_an_admin_cannot_deactivate_themselves(): void
    {
        $this->actingAs($this->super, 'admin')
            ->post("/admin/accounts/{$this->super->id}/toggle")
            ->assertStatus(422);

        $this->assertTrue($this->super->fresh()->is_active);
    }

    public function test_body_admins_cannot_reach_any_setup_page(): void
    {
        $officer = $this->bodyAdmin();
        $fee = Fee::firstOrFail();

        foreach (['/admin/sessions', '/admin/fees', "/admin/fees/{$fee->id}/edit", '/admin/accounts', '/admin/accounts/create', '/admin/audit-logs'] as $url) {
            $this->actingAs($officer, 'admin')->get($url)->assertForbidden();
        }

        $this->actingAs($officer, 'admin')->put("/admin/fees/{$fee->id}", ['name' => 'x', 'amount' => '1'])->assertForbidden();
        $this->actingAs($officer, 'admin')->post('/admin/sessions', ['name' => '2030/2031'])->assertForbidden();
    }

    public function test_a_body_admin_without_a_body_is_refused(): void
    {
        $broken = $this->bodyAdmin('NACOS', ['body_id' => null]);

        $this->actingAs($broken, 'admin')->get('/admin')->assertForbidden();
    }

    // ----------------------------------------------------------------- students (FR-08)

    public function test_super_admin_can_correct_a_student_and_it_is_audited(): void
    {
        $student = $this->student();

        $this->actingAs($this->super, 'admin')->put("/admin/students/{$student->id}", [
            'full_name' => '  Amina   Yusuf  Bello-Ade ', 'level' => 'HND II',
            'phone' => '+234 803 999 8888', 'email' => '',
        ])->assertSessionHasNoErrors();

        $student->refresh();
        $this->assertSame('Amina Yusuf Bello-Ade', $student->full_name);
        $this->assertSame('08039998888', $student->phone);
        $this->assertDatabaseHas('audit_logs', ['action' => 'student_updated']);
    }

    public function test_invalid_phone_or_level_is_rejected_on_edit(): void
    {
        $student = $this->student();

        $this->actingAs($this->super, 'admin')->put("/admin/students/{$student->id}", [
            'full_name' => 'Amina', 'level' => 'HND II', 'phone' => '12345',
        ])->assertSessionHasErrors('phone');

        $this->actingAs($this->super, 'admin')->put("/admin/students/{$student->id}", [
            'full_name' => 'Amina', 'level' => 'ND III', 'phone' => '08031234567',
        ])->assertSessionHasErrors('level');
    }

    public function test_deactivating_a_student_ends_their_session(): void
    {
        $student = $this->student(['password' => 'S3cretPass!', 'activated_at' => now(), 'email' => 'a@example.com']);

        $this->actingAs($student, 'student')->get('/dashboard')->assertOk();

        $this->actingAs($this->super, 'admin')->post("/admin/students/{$student->id}/toggle");
        $this->assertFalse($student->fresh()->is_active);

        $this->actingAs($student->fresh(), 'student')->get('/dashboard')->assertRedirect('/login');
    }

    public function test_reset_activation_lets_the_student_activate_again_with_their_phone(): void
    {
        $student = $this->student(['password' => 'S3cretPass!', 'activated_at' => now(), 'email' => 'old@example.com']);

        $this->actingAs($this->super, 'admin')->post("/admin/students/{$student->id}/reset-activation")->assertRedirect();

        $student->refresh();
        $this->assertNull($student->password);
        $this->assertNull($student->activated_at);

        auth('admin')->logout();
        $this->post('/activate', [
            'reg_no' => 'CST/HND/24/0102', 'phone' => '08031234567', 'email' => 'new@example.com',
            'password' => 'Brand-New-1', 'password_confirmation' => 'Brand-New-1',
        ])->assertRedirect('/dashboard');

        $this->assertSame('new@example.com', $student->fresh()->email);
    }

    public function test_reset_activation_refuses_an_unactivated_student(): void
    {
        $student = $this->student();

        $this->actingAs($this->super, 'admin')
            ->post("/admin/students/{$student->id}/reset-activation")
            ->assertStatus(422);
    }

    public function test_level_move_changes_only_the_chosen_level(): void
    {
        $this->student(['reg_no' => 'CST/ND/25/0001', 'level' => 'ND I', 'phone' => '08031110001']);
        $this->student(['reg_no' => 'CST/ND/25/0002', 'level' => 'ND I', 'phone' => '08031110002']);
        $this->student(['reg_no' => 'CST/ND/24/0003', 'level' => 'ND II', 'phone' => '08031110003']);

        $this->actingAs($this->super, 'admin')
            ->post('/admin/students/levels', ['from' => 'ND I', 'to' => 'ND II'])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, Student::where('level', 'ND II')->count());
        $this->assertSame(0, Student::where('level', 'ND I')->count());
        $this->assertSame(2, AuditLog::where('action', 'level_move')->firstOrFail()->details['students']);

        $this->actingAs($this->super, 'admin')
            ->post('/admin/students/levels', ['from' => 'ND I', 'to' => 'ND I'])
            ->assertSessionHasErrors('to');
    }

    // ----------------------------------------------------------------- body scoping (BR-08)

    public function test_body_admin_only_sees_their_own_bodys_payment_items(): void
    {
        [$nacosItem, $jaseItem] = $this->checkoutWithTwoBodies();

        $nacosAdmin = $this->bodyAdmin('NACOS');
        $jaseAdmin = $this->bodyAdmin('JASE');
        $sotAdmin = $this->bodyAdmin('SOT');

        $this->assertSame([$nacosItem->id], PaymentItem::visibleTo($nacosAdmin)->pluck('id')->all());
        $this->assertSame([$jaseItem->id], PaymentItem::visibleTo($jaseAdmin)->pluck('id')->all());
        $this->assertSame([], PaymentItem::visibleTo($sotAdmin)->pluck('id')->all());
        $this->assertSame(2, PaymentItem::visibleTo($this->super)->count());
    }

    // ----------------------------------------------------------------- audit log (FR-36)

    public function test_audit_log_entries_cannot_be_edited_or_deleted(): void
    {
        $entry = AuditLog::record('test_entry', ['a' => 1], $this->super->id);

        try {
            $entry->update(['action' => 'tampered']);
            $this->fail('update should have been refused');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('cannot be edited', $e->getMessage());
        }

        try {
            $entry->delete();
            $this->fail('delete should have been refused');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('cannot be deleted', $e->getMessage());
        }

        $this->assertSame('test_entry', $entry->fresh()->action);
    }

    public function test_super_admin_can_read_and_filter_the_audit_log(): void
    {
        AuditLog::record('test_entry', ['marker' => 'zzq-marker'], $this->super->id);

        $this->actingAs($this->super, 'admin')->get('/admin/audit-logs')->assertOk()->assertSee('zzq-marker');
        $this->actingAs($this->super, 'admin')->get('/admin/audit-logs?action=test_entry')->assertOk()->assertSee('zzq-marker');
        $this->actingAs($this->super, 'admin')->get('/admin/audit-logs?action=login')->assertOk()->assertDontSee('zzq-marker');
    }
}
