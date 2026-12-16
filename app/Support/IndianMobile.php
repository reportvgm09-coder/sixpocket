<?php

namespace App\Support;

/**
 * Indian mobile numbers, stored as +91 followed by 10 digits.
 */
final class IndianMobile
{
    /**
     * Accepts the usual ways a number is typed (spaces, dashes, brackets,
     * +91, 91 or a leading 0) and returns "+91XXXXXXXXXX", or null when
     * the text isn't an Indian mobile number.
     */
    public static function normalize(string $typed): ?string
    {
        if (preg_match('/[^0-9+\s\-()]/', $typed)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $typed);

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) ? '+91'.$digits : null;
    }

    /**
     * "+919800000001" as staff read it: "+91 98000 00001".
     */
    public static function display(string $stored): string
    {
        return preg_match('/^\+91(\d{5})(\d{5})$/', $stored, $m) ? "+91 {$m[1]} {$m[2]}" : $stored;
    }
}
