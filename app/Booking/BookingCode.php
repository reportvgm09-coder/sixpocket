<?php

namespace App\Booking;

/**
 * Short booking codes that are easy to read out on a call: SP- and four
 * characters, with no look-alikes (no 0, O, 1, I or L).
 */
final class BookingCode
{
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public static function generate(): string
    {
        $code = 'SP-';
        for ($i = 0; $i < 4; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
