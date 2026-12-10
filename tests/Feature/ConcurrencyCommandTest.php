<?php

namespace Tests\Feature;

use App\Models\Receipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

/**
 * The real race (demo:concurrency) needs MySQL and several processes, so it is run by hand.
 * These tests cover the guard rails and the single-process helper it is built on.
 */
class ConcurrencyCommandTest extends TestCase
{
    use RefreshDatabase;
    use PaymentTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPayments();
    }

    public function test_the_race_check_refuses_a_database_that_ignores_locks(): void
    {
        $this->artisan('demo:concurrency', ['count' => 4])
            ->expectsOutputToContain('needs MySQL')
            ->assertFailed();
    }

    public function test_the_race_check_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('demo:concurrency')->assertFailed();
    }

    public function test_the_helper_confirms_one_payment_and_reports_what_happened(): void
    {
        $payment = $this->checkout($this->activatedStudent());

        $this->artisan('demo:confirm', ['payment' => $payment->id])
            ->expectsOutputToContain('"outcome":"confirmed"')
            ->assertSuccessful();

        $this->assertSame('successful', $payment->fresh()->status);
        $this->assertSame(3, Receipt::count());
    }

    public function test_the_helper_reports_a_repeat_as_not_a_fresh_confirmation(): void
    {
        $payment = $this->payInFull($this->activatedStudent());

        $this->artisan('demo:confirm', ['payment' => $payment->id])
            ->expectsOutputToContain('"outcome":"already"')
            ->assertFailed();

        $this->assertSame(3, Receipt::count(), 'no extra receipts');
    }

    public function test_the_helper_refuses_to_run_in_production(): void
    {
        $payment = $this->checkout($this->activatedStudent());
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('demo:confirm', ['payment' => $payment->id])->assertFailed();

        $this->assertSame('pending', $payment->fresh()->status);
    }
}
