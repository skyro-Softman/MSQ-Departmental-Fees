<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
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

    public function test_a_student_can_change_their_password(): void
    {
        $student = $this->student();

        $this->actingAs($student, 'student')->get('/account')->assertOk()->assertSee('Change your password');

        $this->actingAs($student, 'student')->put('/account/password', [
            'current_password' => 'OldPassword1',
            'password' => 'BrandNewPass9', 'password_confirmation' => 'BrandNewPass9',
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertTrue(Hash::check('BrandNewPass9', $student->fresh()->password));

        auth('student')->logout();
        $this->post('/login', ['reg_no' => 'CST/ND/26/0001', 'password' => 'OldPassword1'])->assertSessionHasErrors('login');
        $this->post('/login', ['reg_no' => 'CST/ND/26/0001', 'password' => 'BrandNewPass9'])->assertRedirect('/dashboard');
    }

    public function test_the_current_password_must_be_right(): void
    {
        $student = $this->student();

        $this->actingAs($student, 'student')->put('/account/password', [
            'current_password' => 'wrong', 'password' => 'BrandNewPass9', 'password_confirmation' => 'BrandNewPass9',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('OldPassword1', $student->fresh()->password));
    }

    public function test_weak_or_unchanged_passwords_are_refused(): void
    {
        $student = $this->student();

        foreach ([
            ['short1', 'short1'],                         // too short
            ['OldPassword1', 'OldPassword1'],             // same as current
            ['BrandNewPass9', 'DifferentPass9'],          // confirmation mismatch
        ] as [$password, $confirmation]) {
            $this->actingAs($student, 'student')->put('/account/password', [
                'current_password' => 'OldPassword1', 'password' => $password, 'password_confirmation' => $confirmation,
            ])->assertSessionHasErrors('password');
        }

        $this->assertTrue(Hash::check('OldPassword1', $student->fresh()->password));
    }

    public function test_an_admin_needs_ten_characters_and_the_change_is_audited(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->put('/admin/account/password', [
            'current_password' => 'OldPassword-12345', 'password' => 'only9char', 'password_confirmation' => 'only9char',
        ])->assertSessionHasErrors('password');

        $this->actingAs($admin, 'admin')->put('/admin/account/password', [
            'current_password' => 'OldPassword-12345', 'password' => 'A-Much-Longer-Pass-1', 'password_confirmation' => 'A-Much-Longer-Pass-1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('A-Much-Longer-Pass-1', $admin->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'password_changed', 'admin_id' => $admin->id]);
    }

    public function test_the_guards_do_not_mix(): void
    {
        $student = $this->student();

        $this->get('/account')->assertRedirect('/login');
        $this->get('/admin/account')->assertRedirect('/login');
        $this->actingAs($student, 'student')->get('/admin/account')->assertRedirect('/login');
    }
}
