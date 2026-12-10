<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_formats_kobo_as_naira(): void
    {
        $this->assertSame('₦710.66', Money::naira(71066));
        $this->assertSame('₦1,000.00', Money::naira(100000));
        $this->assertSame('₦0.05', Money::naira(5));
    }

    public function test_plain_is_for_form_fields(): void
    {
        $this->assertSame('710.66', Money::plain(71066));
        $this->assertSame('1000.00', Money::plain(100000));
    }

    public function test_to_kobo_parses_what_people_type(): void
    {
        $this->assertSame(100000, Money::toKobo('1000'));
        $this->assertSame(100050, Money::toKobo('1,000.5'));
        $this->assertSame(70000, Money::toKobo('₦700.00'));
        $this->assertSame(71066, Money::toKobo(' 710.66 '));
    }

    public function test_to_kobo_rejects_everything_else(): void
    {
        foreach (['', 'abc', '-5', '10.999', '1.2.3', '12345678', '1e3', '10,00,0x'] as $bad) {
            $this->assertNull(Money::toKobo($bad), "should reject [{$bad}]");
        }
    }

    public function test_naira_short_drops_the_kobo_only_when_there_are_none(): void
    {
        $this->assertSame('₦1,000', Money::nairaShort(100000));
        $this->assertSame('₦0', Money::nairaShort(0));
        $this->assertSame('₦0.50', Money::nairaShort(50));
        $this->assertSame('₦10,000', Money::nairaShort(1000000));
    }
}
