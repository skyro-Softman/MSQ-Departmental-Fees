<?php

namespace App\Console\Commands;

use App\Services\PaymentService;
use Illuminate\Console\Command;

class ReverifyPendingPayments extends Command
{
    protected $signature = 'payments:reverify {--abandoned : Also re-check payments abandoned in the last 3 days} {--min-age=3 : Skip pending payments younger than this many minutes}';

    protected $description = 'Ask the gateway about pending payments (covers missed webhooks)';

    public function handle(PaymentService $payments): int
    {
        $stats = $payments->reverifyPending((int) $this->option('min-age'), (bool) $this->option('abandoned'));

        $this->info("Checked {$stats['checked']}, confirmed {$stats['confirmed']}, failed {$stats['failed']}, errors {$stats['errors']}.");

        return self::SUCCESS;
    }
}
