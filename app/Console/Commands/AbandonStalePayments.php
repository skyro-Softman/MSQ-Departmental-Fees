<?php

namespace App\Console\Commands;

use App\Services\PaymentService;
use Illuminate\Console\Command;

class AbandonStalePayments extends Command
{
    protected $signature = 'payments:abandon-stale';

    protected $description = 'Abandon payments that stayed pending past the limit, after one last gateway check';

    public function handle(PaymentService $payments): int
    {
        $this->info('Abandoned '.$payments->abandonStale().' payment(s).');

        return self::SUCCESS;
    }
}
