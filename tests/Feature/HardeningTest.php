<?php

namespace Tests\Feature;

use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_on_every_page(): void
    {
        foreach (['/login', '/verify', '/privacy'] as $url) {
            $response = $this->get($url)->assertOk();

            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('X-Frame-Options', 'DENY');
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy'));
            $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
            $this->assertStringNotContainsString('script-src', $response->headers->get('Content-Security-Policy'), 'no scripts are allowed to be added by a loose policy');
        }
    }

    public function test_the_csp_does_not_block_the_redirect_to_the_payment_page(): void
    {
        // form-action would apply to redirects after the POST to /pay, so it must not be set.
        $csp = $this->get('/login')->headers->get('Content-Security-Policy');

        $this->assertStringNotContainsString('form-action', $csp);
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    }

    public function test_pages_for_logged_in_people_are_not_cacheable(): void
    {
        $student = Student::create([
            'reg_no' => 'CST/ND/26/0001', 'full_name' => 'Cache Test', 'level' => 'ND I', 'phone' => '08031234567',
            'email' => 'cache@example.test', 'password' => 'S3cretPass!', 'activated_at' => now(),
        ]);

        $this->assertStringNotContainsString('no-store', $this->get('/login')->headers->get('Cache-Control'));

        $this->actingAs($student, 'student')->get('/dashboard')->assertOk();
        $this->assertStringContainsString('no-store', $this->actingAs($student, 'student')->get('/dashboard')->headers->get('Cache-Control'));
    }

    public function test_the_privacy_notice_is_public_and_says_what_matters(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('Privacy notice')
            ->assertSee('Paystack')
            ->assertSee('never receives or stores your card', false)
            ->assertSee('phone number');
    }

    public function test_the_privacy_notice_is_linked_from_the_footer(): void
    {
        $this->get('/login')->assertSee(route('privacy'), false);
    }
}
