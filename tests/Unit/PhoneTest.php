<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_common_formats_normalise_to_eleven_digits(): void
    {
        $this->assertSame('08031234567', Phone::normalize('08031234567'));
        $this->assertSame('08031234567', Phone::normalize('+234 803 123 4567'));
        $this->assertSame('08031234567', Phone::normalize('2348031234567'));
        $this->assertSame('08031234567', Phone::normalize('8031234567'));   // Excel dropped the zero
        $this->assertSame('08031234567', Phone::normalize('0803-123-4567'));
    }

    public function test_invalid_numbers_return_null(): void
    {
        $this->assertNull(Phone::normalize(''));
        $this->assertNull(Phone::normalize(null));
        $this->assertNull(Phone::normalize('12345'));
        $this->assertNull(Phone::normalize('0603123456789'));
        $this->assertNull(Phone::normalize('06031234567'));
    }
}
