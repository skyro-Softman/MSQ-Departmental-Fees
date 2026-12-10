<?php

namespace App\Support;

final class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /** 100000 => "One Thousand Naira Only"; 123456 => "... Naira, Fifty-Six Kobo Only" */
    public static function naira(int $kobo): string
    {
        $naira = intdiv($kobo, 100);
        $rest = $kobo % 100;

        $text = ($naira === 0 ? 'Zero' : self::number($naira)).' Naira';

        if ($rest > 0) {
            $text .= ', '.self::number($rest).' Kobo';
        }

        return $text.' Only';
    }

    private static function number(int $n): string
    {
        $parts = [];

        foreach ([1000000000 => 'Billion', 1000000 => 'Million', 1000 => 'Thousand'] as $size => $name) {
            if ($n >= $size) {
                $parts[] = self::belowThousand(intdiv($n, $size)).' '.$name;
                $n %= $size;
            }
        }

        if ($n > 0) {
            $parts[] = self::belowThousand($n);
        }

        return implode(' ', $parts);
    }

    private static function belowThousand(int $n): string
    {
        $words = [];

        if ($n >= 100) {
            $words[] = self::ONES[intdiv($n, 100)].' Hundred';
            $n %= 100;
        }

        if ($n > 0) {
            $words[] = $n < 20
                ? self::ONES[$n]
                : self::TENS[intdiv($n, 10)].($n % 10 ? '-'.self::ONES[$n % 10] : '');
        }

        return implode(' ', $words);
    }
}
