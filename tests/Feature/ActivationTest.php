<?php

namespace Tests\Feature;

use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ActivationTest extends TestCase
{
    use RefreshDatabase;

    private function student(array $overrides = []): Student
    {
        return Student::create(array_merge([
            'reg_no' => 'CST/HND/24/0102',
            'full_name' => 'Amina Yusuf Bello',
            'level' => 'HND II',
            'phone' => '08031234567',
        ], $overrides));
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'reg_no' => 'cst/hnd/24/0102',          // case and spacing are forgiven
            'phone' => '+234 803 123 4567',         // so are phone formats
            'email' => 'amina@example.com',
            'password' => 'S3cretPass!',
            'password_confirmation' => 'S3cretPass!',
        ], $overrides);
    }

    public function test_listed_student_with_matching_phone_can_activate(): void
    {
        $this->student();

        $this->post('/activate', $this->payload())->assertRedirect('/dashboard');

        $this->assertAuthenticated('student');
        $student = Student::first();
        $this->assertNotNull($student->activated_at);
        $this->assertSame('amina@example.com', $student->email);
        $this->assertTrue(Hash::check('S3cretPass!', $student->password));
    }

    public function test_wrong_phone_is_rejected_and_nothing_changes(): void
    {
        $this->student();

        $this->post('/activate', $this->payload(['phone' => '08039999999']))
            ->assertSessionHasErrors('reg_no');

        $this->assertGuest('student');
        $this->assertNull(Student::first()->activated_at);
        $this->assertNull(Student::first()->password);
    }

    public function test_unlisted_reg_no_gets_the_same_message_as_a_wrong_phone(): void
    {
        $this->student();

        $this->post('/activate', $this->payload(['phone' => '08039999999']))->assertSessionHasErrors('reg_no');
        $wrongPhoneMessage = session('errors')->first('reg_no');

        $this->post('/activate', $this->payload(['reg_no' => 'CST/ND/26/9999']))->assertSessionHasErrors('reg_no');
        $unlistedMessage = session('errors')->first('reg_no');

        $this->assertSame($wrongPhoneMessage, $unlistedMessage);
        $this->assertSame(0, Student::whereNotNull('activated_at')->count());
    }

    public function test_an_account_cannot_be_activated_twice(): void
    {
        $this->student();
        $this->post('/activate', $this->payload())->assertRedirect('/dashboard');
        $this->post('/logout');

        $this->post('/activate', $this->payload(['email' => 'attacker@example.com', 'password' => 'Other-Pass-1', 'password_confirmation' => 'Other-Pass-1']))
            ->assertSessionHasErrors('reg_no');

        $this->assertSame('amina@example.com', Student::first()->email);
    }

    public function test_deactivated_student_cannot_activate(): void
    {
        $this->student(['is_active' => false]);

        $this->post('/activate', $this->payload())->assertSessionHasErrors('reg_no');
        $this->assertNull(Student::first()->activated_at);
    }

    public function test_activated_student_can_log_in_but_unactivated_cannot(): void
    {
        $this->student();
        $this->student(['reg_no' => 'CST/ND/25/0044', 'phone' => '08032222222']);

        $this->post('/activate', $this->payload());
        $this->post('/logout');

        $this->post('/login', ['reg_no' => 'CST/HND/24/0102', 'password' => 'S3cretPass!'])
            ->assertRedirect('/dashboard');
        $this->post('/logout');

        $this->post('/login', ['reg_no' => 'CST/ND/25/0044', 'password' => ''])
            ->assertSessionHasErrors();
        $this->post('/login', ['reg_no' => 'CST/ND/25/0044', 'password' => 'anything-at-all'])
            ->assertSessionHasErrors('login');
        $this->assertGuest('student');
    }

    public function test_unactivated_student_gets_no_reset_link_path(): void
    {
        $this->student(['email' => 'amina@example.com']);

        $this->post('/forgot-password', ['reg_no' => 'CST/HND/24/0102'])
            ->assertSessionHas('status');

        $this->assertDatabaseCount('password_reset_tokens', 0);
    }
}
