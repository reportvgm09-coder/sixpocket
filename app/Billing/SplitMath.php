<?php

namespace App\Billing;

use InvalidArgumentException;

/**
 * Shares a bill between the people paying: each pays their own items and an
 * equal part of the rest, less the discount in proportion. Everyone's total
 * is in whole rupees, and the lines, discount and totals add up exactly to
 * the bill's.
 */
final class SplitMath
{
    /**
     * @param  list<array{amount_paise: int, payer: ?int}>  $lines  payer: the number of the one who had it, or null when shared
     * @return list<array{lines: array<int, int>, discount_paise: int, total_paise: int}> per payer; lines by their number
     */
    public static function shares(array $lines, int $discountPaise, int $payers): array
    {
        $subtotal = array_sum(array_column($lines, 'amount_paise'));
        $grand = $subtotal - $discountPaise;
        $total = (int) round($grand / 100);

        $own = array_fill(0, $payers, 0);
        foreach ($lines as $line) {
            if ($line['payer'] !== null) {
                $own[$line['payer']] += $line['amount_paise'];
            }
        }
        $shared = $subtotal - array_sum($own);

        // Whole rupees, rounded down; what is left goes one each from the first.
        $rupees = array_map(fn (int $o) => $subtotal ? intdiv($total * ($o * $payers + $shared), $payers * $subtotal) : 0, $own);
        for ($i = 0, $left = $total - array_sum($rupees); $i < $left; $i++) {
            $rupees[$i % $payers]++;
        }
        if (min($rupees) < 1) {
            throw new InvalidArgumentException('This bill is too small to split.');
        }

        // Before rounding off, only the first payer's share isn't whole.
        $net = array_map(fn (int $r) => $r * 100, $rupees);
        $net[0] -= $total * 100 - $grand;

        $discounts = array_map(fn (int $n) => intdiv($discountPaise * $n, $grand), $net);
        $discounts[0] += $discountPaise - array_sum($discounts);

        // What each still has to cover of the shared lines.
        $needs = array_map(fn (int $n, int $d, int $o) => $n + $d - $o, $net, $discounts, $own);
        if (min($needs) < 0) {
            throw new InvalidArgumentException('Share the café items instead.');
        }

        $out = array_map(fn (int $r, int $d) => ['lines' => [], 'discount_paise' => $d, 'total_paise' => $r * 100], $rupees, $discounts);
        $open = $needs;
        $rest = [];
        foreach ($lines as $l => $line) {
            if ($line['payer'] !== null) {
                $out[$line['payer']]['lines'][$l] = $line['amount_paise'];

                continue;
            }
            $rest[$l] = $line['amount_paise'];
            foreach ($needs as $p => $need) {
                $part = $shared ? intdiv($line['amount_paise'] * $need, $shared) : 0;
                $out[$p]['lines'][$l] = $part;
                $open[$p] -= $part;
                $rest[$l] -= $part;
            }
        }
        // The last paise, line by line, to whoever still has some to cover.
        foreach ($rest as $l => $paise) {
            foreach ($open as $p => $need) {
                $part = min($paise, $need);
                $out[$p]['lines'][$l] += $part;
                $open[$p] -= $part;
                $paise -= $part;
            }
        }

        foreach ($out as &$share) {
            $share['lines'] = array_filter($share['lines']);
            ksort($share['lines']);
        }

        return $out;
    }
}
