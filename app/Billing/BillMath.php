<?php

namespace App\Billing;

/**
 * Totals for a bill whose prices include GST.
 */
final class BillMath
{
    /**
     * @param  list<array{amount_paise: int, rate_bp: int}>  $lines
     * @return array{
     *     lines: list<array{discount_share_paise: int, net_paise: int, taxable_paise: int, cgst_paise: int, sgst_paise: int}>,
     *     subtotal_paise: int, discount_paise: int, round_off_paise: int, total_paise: int,
     *     tax_by_rate: array<int, array{taxable_paise: int, cgst_paise: int, sgst_paise: int}>
     * }
     */
    public static function totals(array $lines, ?Discount $discount): array
    {
        $subtotal = array_sum(array_column($lines, 'amount_paise'));
        $discountPaise = $discount && $subtotal > 0 ? $discount->paiseOf($subtotal) : 0;
        $shares = self::spread($discountPaise, array_column($lines, 'amount_paise'));

        $out = [];
        $byRate = [];
        foreach ($lines as $i => $line) {
            $net = $line['amount_paise'] - $shares[$i];
            $taxable = (int) round($net * 10000 / (10000 + $line['rate_bp']));
            $tax = $net - $taxable;
            $cgst = intdiv($tax + 1, 2);           // the odd paisa goes to CGST
            $sgst = $tax - $cgst;

            $out[] = [
                'discount_share_paise' => $shares[$i],
                'net_paise' => $net,
                'taxable_paise' => $taxable,
                'cgst_paise' => $cgst,
                'sgst_paise' => $sgst,
            ];

            $rate = $line['rate_bp'];
            $byRate[$rate] ??= ['taxable_paise' => 0, 'cgst_paise' => 0, 'sgst_paise' => 0];
            $byRate[$rate]['taxable_paise'] += $taxable;
            $byRate[$rate]['cgst_paise'] += $cgst;
            $byRate[$rate]['sgst_paise'] += $sgst;
        }

        $grand = $subtotal - $discountPaise;
        $total = (int) round($grand / 100) * 100;

        return [
            'lines' => $out,
            'subtotal_paise' => $subtotal,
            'discount_paise' => $discountPaise,
            'round_off_paise' => $total - $grand,
            'total_paise' => $total,
            'tax_by_rate' => $byRate,
        ];
    }

    /**
     * Splits an amount over lines in proportion to their sizes. Each share is
     * rounded down; the leftover paise go to the largest line.
     *
     * @param  list<int>  $amounts
     * @return list<int>
     */
    private static function spread(int $amount, array $amounts): array
    {
        $total = array_sum($amounts);
        if ($amount === 0 || $total === 0) {
            return array_fill(0, count($amounts), 0);
        }

        $shares = array_map(fn (int $a) => intdiv($amount * $a, $total), $amounts);
        $largest = array_keys($amounts, max($amounts))[0];
        $shares[$largest] += $amount - array_sum($shares);

        return $shares;
    }
}
