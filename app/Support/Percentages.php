<?php

namespace App\Support;

/**
 * Shares of a total, rounded so they add up to exactly 100.
 *
 * Rounding each share on its own can leave the total at 99.9 or 100.1.
 * Here every share is rounded down, and the units still missing go to the
 * shares that lost the most in rounding (largest remainder method).
 */
class Percentages
{
    /**
     * @param  array<array-key, float|int>  $amounts
     * @return array<array-key, float> Same keys; all zeros when the total is not positive.
     */
    public static function of(array $amounts, int $decimals = 1): array
    {
        $total = array_sum($amounts);
        if ($total <= 0) {
            return array_map(fn () => 0.0, $amounts);
        }

        $scale = 10 ** $decimals;
        $units = [];
        $remainders = [];
        foreach ($amounts as $key => $amount) {
            $exact = $amount / $total * 100 * $scale;
            $units[$key] = (int) floor($exact + 1e-9);
            $remainders[$key] = $exact - $units[$key];
        }

        arsort($remainders);
        $missing = 100 * $scale - array_sum($units);
        foreach (array_keys($remainders) as $key) {
            if ($missing <= 0) {
                break;
            }
            $units[$key]++;
            $missing--;
        }

        return array_map(fn ($unit) => round($unit / $scale, $decimals), $units);
    }
}
