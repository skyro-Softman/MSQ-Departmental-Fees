<?php

namespace App\Console\Commands;

use App\Models\AcademicSession;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Services\FeeCalculator;
use App\Services\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fictitious students and payments for demonstrations and screenshots. Never real data.
 * Payments go through the real confirmation code, so receipt numbering, totals and constraints are genuine.
 */
class SeedDemoData extends Command
{
    protected $signature = 'demo:seed {count=30 : How many fictitious students} {--password=DemoPass123 : Password for every demo student}';

    protected $description = 'Create fictitious students and payments for demonstrations (refuses to run in production)';

    private const FIRST = ['Amina', 'Chinedu', 'Fatima', 'Tunde', 'Grace', 'Ibrahim', 'Blessing', 'Sadiq', 'Ruth', 'Emeka', 'Zainab', 'Daniel', 'Hauwa', 'Peter', 'Mary', 'Yusuf', 'Ngozi', 'Samuel', 'Aisha', 'John'];

    private const LAST = ['Bello', 'Okoro', 'Garba', 'Adebayo', 'Ojo', 'Musa', 'Eze', 'Adamu', 'Ogbu', 'Salisu', 'Abdullahi', 'Okafor', 'Ibrahim', 'Audu', 'Ali', 'Nwosu', 'Danjuma', 'Idoko', 'Attah', 'Ocheni'];

    public function handle(PaymentService $payments, FeeCalculator $calculator): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to run in production.');

            return self::FAILURE;
        }

        $session = AcademicSession::active();
        $fees = Fee::where('is_active', true)->orderBy('id')->get();

        if (! $session || $fees->isEmpty()) {
            $this->error('There is no active session or fee yet. Run: php artisan db:seed');

            return self::FAILURE;
        }

        // PDFs are built on first download; skip them (and emails) so seeding stays fast.
        config(['fees.build_pdfs_on_confirm' => false, 'fees.email_receipts' => false]);

        mt_srand(2026);                                    // the same demo data every time

        $count = max(1, min(500, (int) $this->argument('count')));
        $hash = Hash::make((string) $this->option('password'));
        $levels = config('fees.levels');
        $start = now()->subDays(10);
        $span = 10 * 24 * 60;                              // minutes
        $stats = ['full' => 0, 'partial' => 0, 'none' => 0];

        for ($i = 1; $i <= $count; $i++) {
            // Every random draw happens before any skip, so a re-run makes identical choices.
            $level = $levels[mt_rand(0, count($levels) - 1)];
            $name = self::FIRST[mt_rand(0, count(self::FIRST) - 1)].' '.self::LAST[mt_rand(0, count(self::LAST) - 1)];
            $roll = mt_rand(1, 100);
            $subset = ($roll > 55 && $roll <= 80) ? $this->pick($fees, mt_rand(1, max(1, $fees->count() - 1))) : collect();

            $student = Student::firstOrCreate(
                ['reg_no' => sprintf('DEMO/%s/26/%04d', str_replace(' ', '', $level), $i)],
                [
                    'full_name' => $name,
                    'level' => $level,
                    'phone' => sprintf('0803%07d', $i),
                    'email' => "demo{$i}@example.test",
                    'password' => $hash,
                    'activated_at' => now(),
                ],
            );

            $chosen = $roll <= 55 ? $fees : $subset;
            $chosen = $chosen->whereIn('id', $payments->outstandingFees($student, $session)->pluck('id'));

            if ($chosen->isEmpty()) {
                $stats['none']++;

                continue;
            }

            $feeTotal = (int) $chosen->sum('amount_kobo');
            $total = $calculator->total($feeTotal);
            $when = $start->copy()->addMinutes((int) floor(($i - 1) * $span / $count));

            $payment = Payment::create([
                'student_id' => $student->id,
                'session_id' => $session->id,
                'reference' => 'DEMO-'.Str::upper(Str::random(10)),
                'fee_amount_kobo' => $feeTotal,
                'gateway_charge_kobo' => $total - $feeTotal,
                'total_kobo' => $total,
                'status' => Payment::PENDING,
            ]);

            foreach ($chosen as $fee) {
                $payment->items()->create(['fee_id' => $fee->id, 'body_id' => $fee->body_id, 'amount_kobo' => $fee->amount_kobo]);
            }

            $outcome = $payments->confirm($payment, ['reference' => $payment->reference, 'amount' => $total, 'currency' => 'NGN']);

            if ($outcome !== PaymentService::CONFIRMED) {
                $this->warn("Could not confirm demo payment for {$student->reg_no}: {$outcome}");

                continue;
            }

            // Spread the dates over the last ten days, in the same order as the receipt numbers.
            Payment::whereKey($payment->id)->update(['paid_at' => $when, 'created_at' => $when, 'updated_at' => $when]);
            Receipt::whereHas('item', fn ($q) => $q->where('payment_id', $payment->id))->update(['issued_at' => $when]);

            $chosen->count() === $fees->count() ? $stats['full']++ : $stats['partial']++;
        }

        $this->info("Demo data ready: {$stats['full']} paid in full, {$stats['partial']} paid some fees, {$stats['none']} with nothing to pay or unpaid.");
        $this->line('Log in as a student with a reg. no. like DEMO/NDI/26/0001 and the password '.$this->option('password').'.');

        return self::SUCCESS;
    }

    /**
     * $count fees chosen with mt_rand only, so mt_srand() makes the choice repeatable.
     * (Collection::random() is not guaranteed to follow mt_srand on every PHP version.)
     */
    private function pick($fees, int $count)
    {
        $items = $fees->values()->all();

        for ($j = count($items) - 1; $j > 0; $j--) {
            $r = mt_rand(0, $j);
            [$items[$j], $items[$r]] = [$items[$r], $items[$j]];
        }

        return collect(array_slice($items, 0, $count));
    }
}
