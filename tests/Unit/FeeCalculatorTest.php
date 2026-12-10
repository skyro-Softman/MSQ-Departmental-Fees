<?php

namespace Tests\Unit;

use App\Services\FeeCalculator;
use PHPUnit\Framework\TestCase;

class FeeCalculatorTest extends TestCase
{
    /** Paystack Nigeria: 1.5% + N100, N100 waived under N2,500, capped at N2,000. */
    private function calc(): FeeCalculator
    {
        return new FeeCalculator(150, 10000, 250000, 200000);
    }

    public function test_matches_the_srs_appendix_figures_for_single_fees(): void
    {
        $this->assertSame(101523, $this->calc()->total(100000)); // N1,015.23
        $this->assertSame(71066, $this->calc()->total(70000));   // N710.66
        $this->assertSame(50762, $this->calc()->total(50000));   // N507.62
    }

    public function test_all_three_fees_in_one_checkout(): void
    {
        $this->assertSame(223351, $this->calc()->total(220000)); // N2,233.51
        $this->assertSame(3351, $this->calc()->charge(220000));  // N33.51
    }

    public function test_flat_part_applies_from_n2500(): void
    {
        // 300000 gross-up alone is 304569 (>= 250000), so the N100 is added before grossing up.
        $this->assertSame(314721, $this->calc()->total(300000));
    }

    public function test_the_body_always_receives_at_least_the_fee(): void
    {
        foreach ([50000, 70000, 100000, 220000, 245000, 300000, 1000000, 15000000] as $fee) {
            $total = $this->calc()->total($fee);
            $paystackTakes = intdiv($total * 150 + 9999, 10000) + ($total >= 250000 ? 10000 : 0);
            $paystackTakes = min($paystackTakes, 200000);

            $this->assertGreaterThanOrEqual($fee, $total - $paystackTakes, "fee {$fee}");
        }
    }

    public function test_charge_is_capped(): void
    {
        $this->assertSame(15200000, $this->calc()->total(15000000));
        $this->assertSame(200000, $this->calc()->charge(15000000));
    }

    public function test_zero_fee_costs_nothing(): void
    {
        $this->assertSame(0, $this->calc()->total(0));
    }

    public function test_no_charge_when_rates_are_zero(): void
    {
        $this->assertSame(220000, (new FeeCalculator(0, 0, 250000, 200000))->total(220000));
    }
}
