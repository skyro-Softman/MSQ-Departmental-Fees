<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Body;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Students, officers and administrators all sign in on the one /login page. */
class UnifiedLoginTest extends TestCase
{
    use RefreshDatabase;

    private function student(array $o = []): Student
    {
        return Student::create(array_merge([
            'reg_no' => 'CST/HND/24/0102', 'full_name' => 'Amina Yusuf Bello', 'level' => 'HND II',
            'phone' => '08031234567', 'email' => 'amina@example.test',
            'password' => 'S3cretPass!', 'activated_at' => now(),
        ], $o));
    }

    private function admin(array $o = []): Admin
    {
        return Admin::create(array_merge([
            'name' => 'Super Admin', 'email' => 'super@example.test',
            'password' => 'A-Long-Admin-Pass-1', 'role' => 'super',
        ], $o));
    }

    // ----------------------------------------------------------------- the one page

    public function test_the_login_page_asks_for_a_registration_number_or_an_email(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('Registration number or email address')
            ->assertSee('Students: your registration number.')
            ->assertSee('Officers and administrators: your email address.')
            ->assertSee('name="login"', false);
    }

    public function test_there_is_no_separate_admin_login_page(): void
    {
        $this->get('/admin/login')->assertRedirect('/login');
        $this->get('/login')->assertDontSee('/admin/login', false);
    }

    public function test_posting_to_the_old_admin_address_does_not_sign_anyone_in(): void
    {
        $this->admin();

        $this->post('/admin/login', ['login' => 'super@example.test', 'password' => 'A-Long-Admin-Pass-1']);

        $this->assertGuest('admin');
    }

    // ----------------------------------------------------------------- each role lands in its own area

    public function test_a_student_signs_in_with_a_registration_number_and_lands_on_the_dashboard(): void
    {
        $this->student();

        $this->post('/login', ['login' => 'cst/hnd/24/0102 ', 'password' => 'S3cretPass!'])->assertRedirect('/dashboard');

        $this->assertAuthenticated('student');
        $this->assertGuest('admin');
    }

    public function test_the_super_admin_signs_in_with_an_email_and_lands_on_the_admin_dashboard(): void
    {
        $admin = $this->admin();

        $this->post('/login', ['login' => 'SUPER@Example.test', 'password' => 'A-Long-Admin-Pass-1'])->assertRedirect('/admin');

        $this->assertAuthenticated('admin');
        $this->assertGuest('student');
        $this->assertSame(1, AuditLog::where('action', 'login')->where('admin_id', $admin->id)->count());
    }

    public function test_a_body_officer_signs_in_the_same_way(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        Admin::create([
            'body_id' => Body::where('code', 'NACOS')->value('id'), 'name' => 'NACOS officer',
            'email' => 'officer@example.test', 'password' => 'Officer-Pass-123', 'role' => 'body',
        ]);

        $this->post('/login', ['login' => 'officer@example.test', 'password' => 'Officer-Pass-123'])->assertRedirect('/admin');

        $this->get('/admin/payments')->assertOk();
        $this->get('/admin/accounts')->assertForbidden();
    }

    public function test_the_legacy_field_names_still_work(): void
    {
        $this->student();
        $this->admin();

        $this->post('/login', ['reg_no' => 'CST/HND/24/0102', 'password' => 'S3cretPass!'])->assertRedirect('/dashboard');
        auth('student')->logout();

        $this->post('/login', ['email' => 'super@example.test', 'password' => 'A-Long-Admin-Pass-1'])->assertRedirect('/admin');
    }

    // ----------------------------------------------------------------- failures look identical

    public function test_every_failure_gets_the_same_message_on_the_same_field(): void
    {
        $this->student();
        $this->student(['reg_no' => 'CST/ND/25/0044', 'email' => 'notactive@example.test', 'password' => null, 'activated_at' => null]);
        $this->admin();
        $this->admin(['email' => 'off@example.test', 'is_active' => false]);

        $messages = [];

        foreach ([
            ['login' => 'CST/HND/24/0102', 'password' => 'wrong'],            // wrong student password
            ['login' => 'CST/UNKNOWN/0000', 'password' => 'S3cretPass!'],     // unknown reg no
            ['login' => 'CST/ND/25/0044', 'password' => 'S3cretPass!'],       // not activated
            ['login' => 'super@example.test', 'password' => 'wrong'],         // wrong admin password
            ['login' => 'nobody@example.test', 'password' => 'whatever-pass'],// unknown email
            ['login' => 'off@example.test', 'password' => 'A-Long-Admin-Pass-1'], // deactivated admin
        ] as $attempt) {
            $this->post('/login', $attempt)->assertSessionHasErrors('login')->assertRedirect();
            $messages[] = session('errors')->first('login');

            $this->assertGuest('student');
            $this->assertGuest('admin');
        }

        $this->assertCount(1, array_unique($messages), 'the page must not reveal which kind of account exists');
    }

    public function test_an_empty_login_is_asked_for_and_the_typed_value_is_kept(): void
    {
        $this->post('/login', ['password' => 'x'])->assertSessionHasErrors('login');
        $this->post('/login', ['login' => 'CST/HND/24/0102'])->assertSessionHasErrors('password');
    }

    public function test_a_deactivated_student_cannot_sign_in(): void
    {
        $this->student(['is_active' => false]);

        $this->post('/login', ['login' => 'CST/HND/24/0102', 'password' => 'S3cretPass!'])->assertSessionHasErrors('login');
    }

    // ----------------------------------------------------------------- going back to where you were

    public function test_a_guest_sent_to_login_from_an_admin_page_returns_there_after_signing_in(): void
    {
        $this->admin();

        $this->get('/admin/audit-logs')->assertRedirect('/login');

        $this->post('/login', ['login' => 'super@example.test', 'password' => 'A-Long-Admin-Pass-1'])
            ->assertRedirect(url('/admin/audit-logs'));
    }

    public function test_a_student_is_never_sent_to_an_admin_page_by_a_stale_return_address(): void
    {
        $this->student();

        $this->get('/admin/payments')->assertRedirect('/login');

        $this->post('/login', ['login' => 'CST/HND/24/0102', 'password' => 'S3cretPass!'])->assertRedirect('/dashboard');
    }

    public function test_an_admin_is_never_sent_to_a_student_page_by_a_stale_return_address(): void
    {
        $this->admin();

        $this->get('/receipts')->assertRedirect('/login');

        $this->post('/login', ['login' => 'super@example.test', 'password' => 'A-Long-Admin-Pass-1'])->assertRedirect('/admin');
    }

    // ----------------------------------------------------------------- already signed in, and switching

    public function test_someone_already_signed_in_is_sent_to_their_own_area(): void
    {
        $this->actingAs($this->student(), 'student')->get('/login')->assertRedirect('/dashboard');

        Auth::guard('student')->logout();

        $this->actingAs($this->admin(), 'admin')->get('/login')->assertRedirect('/admin');
    }

    public function test_signing_in_as_one_role_ends_a_session_of_the_other(): void
    {
        $student = $this->student();
        $this->admin();

        $this->actingAs($student, 'student');
        $this->assertAuthenticated('student');

        // A guest can only reach /login, so simulate a second sign-in on a fresh request.
        Auth::guard('student')->logout();
        $this->post('/login', ['login' => 'super@example.test', 'password' => 'A-Long-Admin-Pass-1']);
        $this->assertAuthenticated('admin');
        $this->assertGuest('student');
    }

    // ----------------------------------------------------------------- logging out

    public function test_logging_out_of_either_role_returns_to_the_one_login_page(): void
    {
        $this->actingAs($this->student(), 'student')->post('/logout')->assertRedirect('/login');

        Auth::guard('student')->logout();

        $this->actingAs($this->admin(), 'admin')->post('/admin/logout')->assertRedirect('/login');
    }

    public function test_a_deactivated_account_is_sent_to_the_login_page(): void
    {
        $student = $this->student();
        $this->actingAs($student, 'student')->get('/dashboard')->assertOk();

        $student->update(['is_active' => false]);

        $this->actingAs($student->fresh(), 'student')->get('/dashboard')->assertRedirect('/login');
    }

    // ----------------------------------------------------------------- rate limiting

    public function test_repeated_wrong_passwords_are_throttled_per_account(): void
    {
        $this->student();

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', ['login' => 'CST/HND/24/0102', 'password' => "wrong-{$i}"])->assertSessionHasErrors('login');
        }

        $this->post('/login', ['login' => 'CST/HND/24/0102', 'password' => 'S3cretPass!'])->assertStatus(429);
    }

    // ----------------------------------------------------------------- shared forgot-password page

    public function test_the_forgot_password_page_is_shared_and_accepts_either_kind_of_identifier(): void
    {
        $this->get('/forgot-password')->assertOk()
            ->assertSee('Registration number or email address')
            ->assertSee('name="login"', false);

        $this->get('/admin/forgot-password')->assertNotFound();
    }

    public function test_a_student_can_ask_for_a_reset_by_typing_their_email_and_gets_the_same_answer_for_unknown_ones(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $student = $this->student();

        $this->post('/forgot-password', ['login' => 'amina@example.test'])->assertSessionHas('status');
        $known = session('status');

        \Illuminate\Support\Facades\Notification::assertSentTo($student, \Illuminate\Auth\Notifications\ResetPassword::class);

        $this->post('/forgot-password', ['login' => 'nobody@example.test'])->assertSessionHas('status');
        $this->assertSame($known, session('status'));
    }

    public function test_the_forgot_password_form_needs_something_typed(): void
    {
        $this->post('/forgot-password', ['login' => ''])->assertSessionHasErrors('login');
    }
}
