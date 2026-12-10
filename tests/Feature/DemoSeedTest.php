<?php

namespace Tests\Feature;

use App\Models\Body;
use App\Models\PaymentItem;
use App\Models\Receipt;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_it_creates_fictitious_students_and_real_consistent_payments(): void
    {
        $this->artisan('demo:seed', ['count' => 15])->assertSuccessful();

        $this->assertSame(15, Student::where('reg_no', 'like', 'DEMO/%')->count());
        $this->assertGreaterThan(0, Receipt::count());

        // Receipt numbers are gapless and in order for every body, dated in the same order.
        foreach (Body::all() as $body) {
            $receipts = Receipt::where('body_id', $body->id)->orderBy('receipt_no')->get();

            $this->assertSame(range(1, $receipts->count()), $receipts->pluck('receipt_no')->all(), $body->code);
            $this->assertSame($receipts->count(), $body->last_receipt_no);
            $this->assertSame($receipts->sortBy('issued_at')->pluck('id')->all(), $receipts->pluck('id')->all(), 'dates follow numbering');
        }

        // Every receipt belongs to a paid item, and nobody paid a fee twice.
        $this->assertSame(Receipt::count(), PaymentItem::whereNotNull('paid_key')->count());
        $this->assertSame(PaymentItem::whereNotNull('paid_key')->count(), PaymentItem::whereNotNull('paid_key')->distinct()->count('paid_key'));
    }

    public function test_running_it_twice_changes_nothing_the_second_time(): void
    {
        $this->artisan('demo:seed', ['count' => 10])->assertSuccessful();
        $students = Student::count();
        $receipts = Receipt::count();

        $this->artisan('demo:seed', ['count' => 10])->assertSuccessful();

        $this->assertSame($students, Student::count());
        $this->assertSame($receipts, Receipt::count());
    }

    public function test_demo_students_can_log_in_with_the_demo_password(): void
    {
        $this->artisan('demo:seed', ['count' => 3, '--password' => 'ShowTime-2026'])->assertSuccessful();

        $reg = Student::where('reg_no', 'like', 'DEMO/%')->orderBy('id')->value('reg_no');

        $this->post('/login', ['reg_no' => $reg, 'password' => 'ShowTime-2026'])->assertRedirect('/dashboard');
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('demo:seed')->assertFailed();

        $this->assertSame(0, Student::count());
    }

    public function test_it_needs_the_base_data_first(): void
    {
        \App\Models\AcademicSession::query()->update(['is_active' => false]);

        $this->artisan('demo:seed')->assertFailed();
    }
}
