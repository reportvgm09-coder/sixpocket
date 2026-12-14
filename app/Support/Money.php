<?php

namespace App\Support;

/**
 * Shows paise as rupees, grouped the Indian way: ₹12,34,567.50.
 */
final class Money
{
    public static function format(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);
        $rupees = (string) intdiv($paise, 100);

        if (strlen($rupees) > 3) {
            $rest = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($rupees, 0, -3));
            $rupees = $rest.','.substr($rupees, -3);
        }

        $fraction = $paise % 100 ? sprintf('.%02d', $paise % 100) : '';

        return "{$sign}₹{$rupees}{$fraction}";
    }

    /**
     * A rate in basis points as a percentage: 1800 is 18%, 250 is 2.5%.
     */
    public static function rate(int $basisPoints): string
    {
        $whole = intdiv($basisPoints, 100);
        $fraction = rtrim(sprintf('%02d', $basisPoints % 100), '0');

        return $whole.($fraction === '' ? '' : '.'.$fraction).'%';
    }
}
