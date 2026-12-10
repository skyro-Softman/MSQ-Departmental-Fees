<?php

namespace App\Console\Commands;

use App\Models\AcademicSession;
use App\Models\Body;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Models\Receipt;
use App\Models\Student;
use App\Services\FeeCalculator;
use Illuminate\Console\Command;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * T-10 on a real MySQL database: confirm many payments at the same instant, each in its own PHP
 * process, then check that receipt numbers are unique and consecutive for every body.
 * The automated tests run on SQLite, which ignores row locks, so this is the check that exercises them.
 */
class ConcurrencyCheck extends Command
{
    protected $signature = 'demo:concurrency {count=10 : How many payments to confirm at the same instant}';

    protected $description = 'Confirm many payments simultaneously and verify receipt numbering (MySQL only, never in production)';

    public function handle(FeeCalculator $calculator): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to run in production.');

            return self::FAILURE;
        }

        $driver = config('database.connections.'.config('database.default').'.driver');

        if ($driver !== 'mysql') {
            $this->error("This check needs MySQL. The current database is '{$driver}', which ignores row locks.");

            return self::FAILURE;
        }

        $session = AcademicSession::active();
        $fees = Fee::where('is_active', true)->orderBy('id')->get();

        if (! $session || $fees->isEmpty()) {
            $this->error('There is no active session or fee yet. Run: php artisan db:seed');

            return self::FAILURE;
        }

        $count = max(2, min(40, (int) $this->argument('count')));

        $before = Body::pluck('last_receipt_no', 'id')->all();
        $tag = now()->format('His');
        $ids = [];

        $feeTotal = (int) $fees->sum('amount_kobo');
        $total = $calculator->total($feeTotal);

        for ($i = 1; $i <= $count; $i++) {
            $student = Student::create([
                'reg_no' => sprintf('RACE/%s/%03d', $tag, $i),
                'full_name' => "Race Test {$i}",
                'level' => 'ND I',
                'phone' => sprintf('0804%07d', $i),
                'activated_at' => now(),
            ]);

            $payment = Payment::create([
                'student_id' => $student->id,
                'session_id' => $session->id,
                'reference' => 'RACE-'.Str::upper(Str::random(10)),
                'fee_amount_kobo' => $feeTotal,
                'gateway_charge_kobo' => $total - $feeTotal,
                'total_kobo' => $total,
                'status' => Payment::PENDING,
            ]);

            foreach ($fees as $fee) {
                $payment->items()->create(['fee_id' => $fee->id, 'body_id' => $fee->body_id, 'amount_kobo' => $fee->amount_kobo]);
            }

            $ids[] = $payment->id;
        }

        $this->info("Created {$count} pending payments. Starting {$count} processes; they all wait, then confirm together...");

        // Each child needs a moment to boot Laravel, so they all wait for the same future instant.
        $at = microtime(true) + 5.0;

        $results = Process::pool(function (Pool $pool) use ($ids, $at) {
            foreach ($ids as $id) {
                $pool->command([PHP_BINARY, base_path('artisan'), 'demo:confirm', (string) $id, '--at='.sprintf('%.6F', $at)])
                    ->timeout(180);
            }
        })->start()->wait();

        $outcomes = [];
        $starts = [];

        foreach ($results as $result) {
            foreach (preg_split('/\R/', trim($result->output())) as $line) {
                if (str_starts_with($line, '{') && ($data = json_decode($line, true))) {
                    $outcomes[] = $data['outcome'];
                    $starts[] = $data['started'];
                }
            }

            if ($result->failed() && trim($result->errorOutput()) !== '') {
                $this->warn(Str::limit(trim($result->errorOutput()), 300));
            }
        }

        $problems = $this->verify($ids, $before, $count, $outcomes);

        if ($starts) {
            $this->line(sprintf('All %d confirmations started within %.1f ms of each other.', count($starts), (max($starts) - min($starts)) * 1000));
        }

        $this->newLine();
        $this->table(['Body', 'Counter before', 'Counter after', 'Receipts issued'], Body::orderBy('id')->get()->map(fn (Body $b) => [
            $b->code, $before[$b->id], $b->last_receipt_no,
            Receipt::where('body_id', $b->id)->whereHas('item', fn ($q) => $q->whereIn('payment_id', $ids))->count(),
        ])->all());

        if ($problems) {
            $this->error('FAILED');
            foreach ($problems as $problem) {
                $this->line(" - {$problem}");
            }

            return self::FAILURE;
        }

        $this->info("PASSED: {$count} simultaneous payments, no duplicate or missing receipt numbers.");
        $this->line('The test data is fictitious (reg. nos. RACE/...). Run migrate:fresh --seed to clear it.');

        return self::SUCCESS;
    }

    /** @return string[] what went wrong, empty when everything is right */
    private function verify(array $ids, array $before, int $count, array $outcomes): array
    {
        $problems = [];

        if (count($outcomes) !== $count) {
            $problems[] = 'Only '.count($outcomes)." of {$count} processes reported back.";
        }

        $notConfirmed = array_filter($outcomes, fn ($o) => $o !== 'confirmed');
        if ($notConfirmed) {
            $problems[] = count($notConfirmed).' payment(s) were not confirmed: '.implode(', ', array_unique($notConfirmed));
        }

        if (Payment::whereIn('id', $ids)->where('status', Payment::SUCCESSFUL)->count() !== $count) {
            $problems[] = 'Not every payment ended as successful.';
        }

        $receipts = Receipt::whereHas('item', fn ($q) => $q->whereIn('payment_id', $ids))->get();
        $itemsPerBody = PaymentItem::whereIn('payment_id', $ids)->get()->groupBy('body_id')->map->count();

        foreach (Body::orderBy('id')->get() as $body) {
            $expected = $itemsPerBody[$body->id] ?? 0;
            $numbers = $receipts->where('body_id', $body->id)->pluck('receipt_no')->sort()->values()->all();
            $wanted = $expected ? range($before[$body->id] + 1, $before[$body->id] + $expected) : [];

            if ($numbers !== $wanted) {
                $problems[] = "{$body->code}: numbers were [".implode(', ', $numbers).'] but should be ['.implode(', ', $wanted).'].';
            }

            if ($body->last_receipt_no !== $before[$body->id] + $expected) {
                $problems[] = "{$body->code}: the counter is {$body->last_receipt_no}, expected ".($before[$body->id] + $expected).'.';
            }
        }

        if ($receipts->pluck('receipt_code')->unique()->count() !== $receipts->count()) {
            $problems[] = 'Two receipts share a receipt code.';
        }

        return $problems;
    }
}
