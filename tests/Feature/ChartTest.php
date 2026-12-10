<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\Admin;
use App\Models\Body;
use App\Models\Payment;
use App\Services\PaymentReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PaymentTestHelpers;
use Tests\TestCase;

class ChartTest extends TestCase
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
            'name' => "{$code} officer", 'email' => strtolower($code).'-chart@example.test',
            'password' => 'Passw0rd-long', 'role' => 'body',
        ]);
    }

    private function backdate(Payment $payment, int $daysAgo): void
    {
        $when = now()->subDays($daysAgo)->setTime(10, 30);
        Payment::whereKey($payment->id)->update(['paid_at' => $when, 'created_at' => $when]);
    }

    private function daily(Admin $admin, int $days = 7): array
    {
        return app(PaymentReportService::class)->dailyCollections($admin, $days);
    }

    // ----------------------------------------------------------------- the numbers

    public function test_daily_collections_has_one_entry_per_day_with_zeros_filled_in(): void
    {
        $paid = $this->payInFull($this->activatedStudent());
        $this->backdate($paid, 3);

        $days = $this->daily($this->super, 7);

        $this->assertCount(7, $days);
        $this->assertSame(now()->format('Y-m-d'), end($days)['date']->format('Y-m-d'));
        $this->assertSame(now()->subDays(6)->format('Y-m-d'), $days[0]['date']->format('Y-m-d'));

        $this->assertSame(220000, $days[3]['kobo']);          // 3 days ago is index 3 of 0..6
        $this->assertSame(3, $days[3]['count']);
        $this->assertSame(0, $days[6]['kobo'], 'today has nothing');
        $this->assertSame(220000, array_sum(array_column($days, 'kobo')));
    }

    public function test_payments_outside_the_window_or_not_successful_are_left_out(): void
    {
        $old = $this->payInFull($this->activatedStudent());
        $this->backdate($old, 20);                                    // older than 7 days

        $this->checkout($this->activatedStudent());                    // pending only

        $failed = $this->checkout($this->activatedStudent());
        $this->gateway->fail($failed);
        $this->artisan('payments:reverify', ['--min-age' => 0]);

        $this->assertSame(0, array_sum(array_column($this->daily($this->super, 7), 'kobo')));
        $this->assertSame(220000, array_sum(array_column($this->daily($this->super, 30), 'kobo')), 'inside a 30-day window it counts');
    }

    public function test_another_session_is_not_mixed_in(): void
    {
        $this->payInFull($this->activatedStudent());

        $next = AcademicSession::create(['name' => '2027/2028', 'is_active' => false]);
        AcademicSession::query()->update(['is_active' => false]);
        $next->update(['is_active' => true]);

        $this->assertSame(0, array_sum(array_column($this->daily($this->super, 7), 'kobo')));
    }

    public function test_a_body_admin_only_gets_their_own_bodys_money(): void
    {
        $this->payInFull($this->activatedStudent());

        $this->assertSame(100000, array_sum(array_column($this->daily($this->officer('NACOS')), 'kobo')));
        $this->assertSame(70000, array_sum(array_column($this->daily($this->officer('JASE')), 'kobo')));
        $this->assertSame(50000, array_sum(array_column($this->daily($this->officer('SOT')), 'kobo')));
        $this->assertSame(220000, array_sum(array_column($this->daily($this->super), 'kobo')));
    }

    public function test_with_no_active_session_there_is_nothing_to_chart(): void
    {
        $this->payInFull($this->activatedStudent());
        AcademicSession::query()->update(['is_active' => false]);

        $this->assertSame(0, array_sum(array_column($this->daily($this->super), 'kobo')));
        $this->assertCount(7, $this->daily($this->super));
    }

    // ----------------------------------------------------------------- the page

    public function test_the_dashboard_draws_the_chart_without_any_script(): void
    {
        $this->payInFull($this->activatedStudent());
        $this->payInFull($this->activatedStudent());

        $page = $this->actingAs($this->super, 'admin')->get('/admin')->assertOk();

        $page->assertSee('Collected per day')
            ->assertSee('<svg', false)
            ->assertSee('role="img"', false)
            ->assertSee('class="chart-bar"', false)
            ->assertSee('₦4,400.00')                                 // two students x N2,200
            ->assertSee('Show the figures')
            ->assertDontSee('<script', false);

        $this->assertStringNotContainsString('script-src', $page->headers->get('Content-Security-Policy'));
    }

    public function test_the_figures_table_has_one_row_per_day_and_follows_the_range(): void
    {
        $admin = $this->actingAs($this->super, 'admin');

        $this->assertSame(14, substr_count($admin->get('/admin')->getContent(), '<tr data-day='));
        $this->assertSame(7, substr_count($admin->get('/admin?days=7')->getContent(), '<tr data-day='));
        $this->assertSame(30, substr_count($admin->get('/admin?days=30')->getContent(), '<tr data-day='));
        $this->assertSame(14, substr_count($admin->get('/admin?days=999')->getContent(), '<tr data-day='), 'unknown ranges fall back to 14');
        $this->assertSame(14, substr_count($admin->get('/admin?days=abc')->getContent(), '<tr data-day='));
    }

    public function test_an_empty_period_says_so_instead_of_drawing_an_empty_chart(): void
    {
        $page = $this->actingAs($this->super, 'admin')->get('/admin')->assertOk();

        $page->assertSee('No payments in the last 14 days')
            ->assertDontSee('class="chart-bar"', false);
    }

    public function test_a_body_admin_chart_shows_only_their_money(): void
    {
        $this->payInFull($this->activatedStudent());

        $page = $this->actingAs($this->officer('JASE'), 'admin')->get('/admin')->assertOk();

        $page->assertSee('₦700.00')
            ->assertDontSee('₦2,200.00')
            ->assertDontSee('₦1,000.00')
            ->assertDontSee('Collected per fee');
    }

    public function test_the_super_admin_also_sees_collected_per_fee(): void
    {
        $this->payInFull($this->activatedStudent());

        $this->actingAs($this->super, 'admin')->get('/admin')
            ->assertOk()
            ->assertSee('Collected per fee')
            ->assertSee('class="hbar"', false);
    }

    public function test_each_fee_shows_how_many_students_have_paid(): void
    {
        $this->payInFull($this->activatedStudent());
        $this->payInFull($this->activatedStudent());
        $this->activatedStudent();                                    // has not paid

        $this->actingAs($this->officer('NACOS'), 'admin')->get('/admin')
            ->assertOk()
            ->assertSee('2 of 3 students have paid (67%)')
            ->assertSee('class="meter"', false);
    }

    public function test_the_chart_labels_every_amount_in_its_hover_text(): void
    {
        $paid = $this->payInFull($this->activatedStudent());
        $this->backdate($paid, 2);

        $page = $this->actingAs($this->super, 'admin')->get('/admin')->assertOk();

        $page->assertSee(now()->subDays(2)->format('j M').': ₦2,200.00 (3 payments)');
    }
}
