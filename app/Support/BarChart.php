<?php

namespace App\Support;

/** Geometry for a simple server-drawn SVG bar chart (no JavaScript, so it works under the strict CSP). */
final class BarChart
{
    /**
     * @param  int[]  $values  amounts in kobo, one per bar
     * @return array<string, mixed>
     */
    public static function layout(array $values, int $width = 640, int $height = 240): array
    {
        $padL = 64;
        $padR = 8;
        $padT = 12;
        $padB = 34;

        $plotW = $width - $padL - $padR;
        $plotH = $height - $padT - $padB;
        $baseY = $padT + $plotH;

        $n = max(1, count($values));
        $maxKobo = self::niceMax($values ? max($values) : 0);
        $slot = $plotW / $n;
        $barW = max(2.0, $slot * 0.7);

        $bars = [];
        foreach (array_values($values) as $i => $value) {
            $h = $maxKobo > 0 ? (int) round($value / $maxKobo * $plotH) : 0;

            $bars[] = [
                'x' => round($padL + $i * $slot + ($slot - $barW) / 2, 1),
                'y' => $baseY - $h,
                'w' => round($barW, 1),
                'h' => $h,
                'cx' => round($padL + $i * $slot + $slot / 2, 1),
                'value' => $value,
            ];
        }

        $ticks = [];
        foreach ([0, 0.5, 1] as $fraction) {
            $ticks[] = ['y' => round($baseY - $fraction * $plotH, 1), 'value' => (int) round($maxKobo * $fraction)];
        }

        return [
            'width' => $width, 'height' => $height,
            'padL' => $padL, 'plotW' => $plotW, 'baseY' => $baseY,
            'bars' => $bars, 'ticks' => $ticks, 'maxKobo' => $maxKobo,
            'empty' => ! $values || max($values) === 0,
        ];
    }

    /** Round a maximum up to a tidy naira value (1, 2 or 5 times a power of ten), returned in kobo. */
    public static function niceMax(int $kobo): int
    {
        if ($kobo <= 0) {
            return 0;
        }

        $naira = max(1, (int) ceil($kobo / 100));
        $power = 10 ** (int) floor(log10($naira));
        $norm = $naira / $power;
        $nice = $norm <= 1 ? 1 : ($norm <= 2 ? 2 : ($norm <= 5 ? 5 : 10));

        return (int) ($nice * $power * 100);
    }
}
