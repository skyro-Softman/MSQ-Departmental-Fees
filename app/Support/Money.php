<?php

namespace App\Support;

final class Money
{
    /** Format whole kobo as naira without touching floats: 71066 => ₦710.66 */
    public static function naira(int $kobo): string
    {
        return sprintf('₦%s.%02d', number_format(intdiv($kobo, 100)), $kobo % 100);
    }

    /** Compact label for chart axes: whole naira without ".00" (₦1,000), otherwise full (₦0.50). */
    public static function nairaShort(int $kobo): string
    {
        return $kobo % 100 === 0 ? '₦'.number_format(intdiv($kobo, 100)) : self::naira($kobo);
    }

    /** For form fields: 71066 => "710.66" (no symbol, no thousands separator). */
    public static function plain(int $kobo): string
    {
        return sprintf('%d.%02d', intdiv($kobo, 100), $kobo % 100);
    }

    /**
     * Parse what a person types ("1000", "1,000.50", "₦700") into whole kobo.
     * Returns null for anything else: negatives, 3 decimal places, letters, over 7 digits.
     */
    public static function toKobo(string $input): ?int
    {
        $clean = str_replace([',', ' ', '₦'], '', trim($input));

        if (! preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/', $clean, $m)) {
            return null;
        }

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
