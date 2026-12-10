<?php

namespace Tests\Unit;

use App\Support\BarChart;
use PHPUnit\Framework\TestCase;

class BarChartTest extends TestCase
{
    public function test_the_axis_maximum_is_a_tidy_number_at_or_above_the_data(): void
    {
        $this->assertSame(0, BarChart::niceMax(0));
        $this->assertSame(100, BarChart::niceMax(100));              // N1
        $this->assertSame(100000, BarChart::niceMax(100000));        // N1,000 stays N1,000
        $this->assertSame(200000, BarChart::niceMax(100001));        // just over: N2,000
        $this->assertSame(500000, BarChart::niceMax(220000));        // N2,200 => N5,000
        $this->assertSame(500000, BarChart::niceMax(440000));        // N4,400 => N5,000
        $this->assertSame(1000000, BarChart::niceMax(550000));       // N5,500 => N10,000

        foreach ([1, 99, 100, 101, 12345, 220000, 440000, 987654, 50000000] as $kobo) {
            $this->assertGreaterThanOrEqual($kobo, BarChart::niceMax($kobo), "max for {$kobo}");
        }
    }

    public function test_bar_heights_are_proportional_and_fit_inside_the_plot(): void
    {
        $chart = BarChart::layout([0, 220000, 440000, 100000], 640, 240);
        $plotH = 240 - 12 - 34;

        $this->assertCount(4, $chart['bars']);
        $this->assertSame(500000, $chart['maxKobo']);
        $this->assertSame(0, $chart['bars'][0]['h']);
        $this->assertSame((int) round(440000 / 500000 * $plotH), $chart['bars'][2]['h']);
        $this->assertEqualsWithDelta(2 * $chart['bars'][1]['h'], $chart['bars'][2]['h'], 1, 'double the money, double the height (to a pixel)');

        foreach ($chart['bars'] as $bar) {
            $this->assertGreaterThanOrEqual(0, $bar['h']);
            $this->assertLessThanOrEqual($plotH, $bar['h']);
            $this->assertSame($chart['baseY'], $bar['y'] + $bar['h'], 'bars stand on the baseline');
            $this->assertGreaterThanOrEqual($chart['padL'], $bar['x']);
            $this->assertLessThanOrEqual($chart['padL'] + $chart['plotW'], $bar['x'] + $bar['w']);
        }
    }

    public function test_the_ticks_run_from_zero_to_the_maximum(): void
    {
        $chart = BarChart::layout([440000]);

        $this->assertSame([0, 250000, 500000], array_column($chart['ticks'], 'value'));
        $this->assertEquals($chart['baseY'], $chart['ticks'][0]['y']);
        $this->assertLessThan($chart['ticks'][0]['y'], $chart['ticks'][2]['y'], 'the top tick is higher up the page');
    }

    public function test_no_money_means_an_empty_chart_not_a_divide_by_zero(): void
    {
        $this->assertTrue(BarChart::layout([0, 0, 0])['empty']);
        $this->assertTrue(BarChart::layout([])['empty']);
        $this->assertFalse(BarChart::layout([0, 1])['empty']);
        $this->assertSame(0, BarChart::layout([0, 0])['bars'][1]['h']);
    }

    public function test_a_single_bar_and_a_busy_month_both_lay_out(): void
    {
        $this->assertCount(1, BarChart::layout([100000])['bars']);

        $month = BarChart::layout(array_fill(0, 30, 100000));
        $this->assertCount(30, $month['bars']);
        $this->assertGreaterThan(2, $month['bars'][0]['w']);
    }
}
