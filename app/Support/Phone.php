<?php

namespace App\Support;

final class Phone
{
    /**
     * Normalise a Nigerian mobile number to 11 digits (08031234567).
     * Accepts +234 803 123 4567, 234803..., 803... (Excel drops the leading zero).
     * Returns null when the value is empty or not a valid mobile number.
     */
    public static function normalize(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 13 && str_starts_with($digits, '234')) {
            $digits = '0'.substr($digits, 3);
        } elseif (strlen($digits) === 10 && $digits[0] !== '0') {
            $digits = '0'.$digits;
        }

        // 070x, 071x, 080x, 081x, 090x, 091x
        return preg_match('/^0[789][01]\d{8}$/', $digits) === 1 ? $digits : null;
    }
}
