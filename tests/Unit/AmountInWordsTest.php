<?php

namespace Tests\Unit;

use App\Support\AmountInWords;
use PHPUnit\Framework\TestCase;

class AmountInWordsTest extends TestCase
{
    public function test_the_three_fees(): void
    {
        $this->assertSame('One Thousand Naira Only', AmountInWords::naira(100000));
        $this->assertSame('Seven Hundred Naira Only', AmountInWords::naira(70000));
        $this->assertSame('Five Hundred Naira Only', AmountInWords::naira(50000));
    }

    public function test_larger_and_compound_amounts(): void
    {
        $this->assertSame('Two Thousand Two Hundred Naira Only', AmountInWords::naira(220000));
        $this->assertSame('One Thousand Five Hundred Naira Only', AmountInWords::naira(150000));
        $this->assertSame('Twenty-One Naira Only', AmountInWords::naira(2100));
        $this->assertSame('Fifteen Naira Only', AmountInWords::naira(1500));
        $this->assertSame('One Million Naira Only', AmountInWords::naira(100000000));
        $this->assertSame('One Million Two Hundred Thousand Naira Only', AmountInWords::naira(120000000));
    }

    public function test_kobo_are_spelled_out(): void
    {
        $this->assertSame('One Thousand Two Hundred Thirty-Four Naira, Fifty-Six Kobo Only', AmountInWords::naira(123456));
        $this->assertSame('Zero Naira, Five Kobo Only', AmountInWords::naira(5));
    }

    public function test_zero(): void
    {
        $this->assertSame('Zero Naira Only', AmountInWords::naira(0));
    }
}
