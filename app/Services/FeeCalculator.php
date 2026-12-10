<?php

namespace App\Services;

/**
 * Works out what the student is charged so the bodies receive their full fees.
 * Integer maths only. Rates are configuration: check them against Paystack's current pricing.
 */
class FeeCalculator
{
    public function __construct(
        private int $rateBps,
        private int $flatKobo,
        private int $flatWaivedBelowKobo,
        private int $capKobo,
    ) {
    }

    public static function fromConfig(): self
    {
        $c = config('fees.gateway');

        return new self($c['rate_bps'], $c['flat_kobo'], $c['flat_waived_below_kobo'], $c['cap_kobo']);
    }

    /** Total the student pays for $feeKobo of fees. */
    public function total(int $feeKobo): int
    {
        if ($feeKobo <= 0) {
            return 0;
        }

        // Paystack waives the flat part when the transaction is under the threshold.
        $total = $this->gross($feeKobo);

        if ($total >= $this->flatWaivedBelowKobo) {
            $total = $this->gross($feeKobo + $this->flatKobo);
        }

        // Paystack never takes more than the cap, so neither do we.
        if ($total - $feeKobo > $this->capKobo) {
            $total = $feeKobo + $this->capKobo;
        }

        return $total;
    }

    /** The extra amount on top of the fees. */
    public function charge(int $feeKobo): int
    {
        return $this->total($feeKobo) - $feeKobo;
    }

    /** ceil($net / (1 - rate)) without floats. */
    private function gross(int $net): int
    {
        $denominator = 10000 - $this->rateBps;

        return intdiv($net * 10000 + $denominator - 1, $denominator);
    }
}
