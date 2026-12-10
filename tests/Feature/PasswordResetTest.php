<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Student;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function student(): Student
    {
        return Student::create([
            'reg_no' => 'CST/ND/26/0001', 'full_name' => 'Ada Obi', 'level' => 'ND I', 'phone' => '08031234567',
            'email' => 'ada@example.test', 'password' => 'OldPassword1', 'activated_at' => now(),
        ]);
    }

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Super', 'email' => 'super@example.test', 'password' => 'OldPassword-12345', 'role' => 'super',
        ]);
    }

    /** Request a reset and return [token, link] from the notification that would be emailed. */
    private function requestReset(string $url, array $data, $notifiable): array
    {
        Notification::fake();

        $this->post($url, $data)->assertSessionHas('status');

        $captured = [];
        Notification::assertSentTo($notifiable, ResetPassword::class, function (ResetPassword $n) use ($notifiable, &$captured) {
            $captured = [$n->token, $n->toMail($notifiable)->actionUrl];

            return true;
        });

        return $captured;
    }

    public function test_a_student_resets_their_password_through_the_emailed_link(): void
    {
        $student = $this->student();

        [$token, $link] = $this->requestReset('/forgot-password', ['reg_no' => ' cst/nd/26/0001 '], $student);

        $this->assertStringContainsString("/reset-password/{$token}", $link);
        $this->assertStringContainsString('ada%40example.test', $link);
        $this->assertStringNotContainsString('/admin/', $link);

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'ada@example.test',
            'password' => 'BrandNewPass9', 'password_confirmation' => 'BrandNewPass9',
        ])->assertRedirect('/login')->assertSessionHas('status');

        $this->assertTrue(Hash::check('BrandNewPass9', $student->fresh()->password));
        $this->post('/login', ['reg_no' => 'CST/ND/26/0001', 'password' => 'BrandNewPass9'])->assertRedirect('/dashboard');
    }

    public function test_a_reset_link_works_once_only(): void
    {
        $student = $this->student();
        [$token] = $this->requestReset('/forgot-password', ['reg_no' => 'CST/ND/26/0001'], $student);

        $payload = ['token' => $token, 'email' => 'ada@example.test', 'password' => 'BrandNewPass9', 'password_confirmation' => 'BrandNewPass9'];

        $this->post('/reset-password', $payload)->assertSessionHasNoErrors();
        $this->post('/reset-password', array_merge($payload, ['password' => 'AnotherPass99', 'password_confirmation' => 'AnotherPass99']))
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('BrandNewPass9', $student->fresh()->password));
    }

    public function test_a_reset_link_expires(): void
    {
        $student = $this->student();
        [$token] = $this->requestReset('/forgot-password', ['reg_no' => 'CST/ND/26/0001'], $student);

        $this->travel(61)->minutes();

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'ada@example.test',
            'password' => 'BrandNewPass9', 'password_confirmation' => 'BrandNewPass9',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('OldPassword1', $student->fresh()->password));
    }

    public function test_the_link_does_not_work_with_someone_elses_email(): void
    {
        $student = $this->student();
        Student::create([
            'reg_no' => 'CST/ND/26/0002', 'full_name' => 'Bola', 'level' => 'ND I', 'phone' => '08032345678',
            'email' => 'bola@example.test', 'password' => 'BolaPassword1', 'activated_at' => now(),
        ]);
        [$token] = $this->requestReset('/forgot-password', ['reg_no' => 'CST/ND/26/0001'], $student);

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'bola@example.test',
            'password' => 'HijackedPass9', 'password_confirmation' => 'HijackedPass9',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('BolaPassword1', Student::where('email', 'bola@example.test')->first()->password));
    }

    public function test_unknown_and_unactivated_accounts_get_the_same_answer_and_no_email(): void
    {
        Notification::fake();
        Student::create(['reg_no' => 'CST/ND/26/0003', 'full_name' => 'Not Yet', 'level' => 'ND I', 'phone' => '08033456789', 'email' => 'notyet@example.test']);

        $this->post('/forgot-password', ['reg_no' => 'CST/ND/26/9999'])->assertSessionHas('status');
        $unknownAnswer = session('status');

        $this->post('/forgot-password', ['reg_no' => 'CST/ND/26/0003'])->assertSessionHas('status');
        $unactivatedAnswer = session('status');

        $this->assertSame($unknownAnswer, $unactivatedAnswer);
        Notification::assertNothingSent();
    }

    public function test_an_admin_resets_through_the_admin_link(): void
    {
        $admin = $this->admin();

        [$token, $link] = $this->requestReset('/forgot-password', ['login' => 'SUPER@example.test'], $admin);

        $this->assertStringContainsString("/admin/reset-password/{$token}", $link);

        $this->post('/admin/reset-password', [
            'token' => $token, 'email' => 'super@example.test',
            'password' => 'A-Brand-New-Pass-1', 'password_confirmation' => 'A-Brand-New-Pass-1',
        ])->assertRedirect('/login');

        $this->assertTrue(Hash::check('A-Brand-New-Pass-1', $admin->fresh()->password));
    }

    public function test_a_student_token_does_not_reset_an_admin_account(): void
    {
        $student = $this->student();
        $admin = $this->admin();
        [$token] = $this->requestReset('/forgot-password', ['reg_no' => 'CST/ND/26/0001'], $student);

        $this->post('/admin/reset-password', [
            'token' => $token, 'email' => $admin->email,
            'password' => 'HijackedPass-123', 'password_confirmation' => 'HijackedPass-123',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('OldPassword-12345', $admin->fresh()->password));
    }
}
