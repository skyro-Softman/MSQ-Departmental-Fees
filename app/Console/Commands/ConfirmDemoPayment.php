<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Console\Command;

/** Helper for demo:concurrency. One child process confirms one payment at a given instant. */
class ConfirmDemoPayment extends Command
{
    protected $signature = 'demo:confirm {payment : Payment id} {--at=0 : Unix time (with decimals) to wait for before confirming}';

    protected $description = 'Confirm one demo payment at an exact moment (used by demo:concurrency)';

    protected $hidden = true;

    public function handle(PaymentService $payments): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to run in production.');

            return self::FAILURE;
        }

        config(['fees.build_pdfs_on_confirm' => false, 'fees.email_receipts' => false]);

        $payment = Payment::findOrFail((int) $this->argument('payment'));

        // Every child waits here, so they all start the real work together once they have booted.
        $at = (float) $this->option('at');
        while (microtime(true) < $at) {
            usleep(200);
        }

        $started = microtime(true);
        $outcome = $payments->confirm($payment, [
            'reference' => $payment->reference,
            'amount' => $payment->total_kobo,
            'currency' => 'NGN',
        ]);

        $this->line(json_encode(['payment' => $payment->id, 'outcome' => $outcome, 'started' => $started]));

        return $outcome === PaymentService::CONFIRMED ? self::SUCCESS : self::FAILURE;
    }
}
