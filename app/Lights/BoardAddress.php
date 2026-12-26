<?php

namespace App\Lights;

/**
 * Where a relay board may be: a private IPv4 address, with an optional port.
 * The PC calls it with a password, so nothing beyond the club's own network
 * is accepted.
 */
final class BoardAddress
{
    private const PRIVATE = ['10.0.0.0' => 8, '172.16.0.0' => 12, '192.168.0.0' => 16];

    public static function valid(string $address): bool
    {
        if (! preg_match('/\A(\d{1,3}(?:\.\d{1,3}){3})(?::(\d{1,5}))?\z/', $address, $part)) {
            return false;
        }
        $ip = filter_var($part[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? ip2long($part[1]) : false;
        $port = (int) ($part[2] ?? 80);
        if ($ip === false || $port < 1 || $port > 65535) {
            return false;
        }

        foreach (self::PRIVATE as $network => $bits) {
            if ($ip >> (32 - $bits) === ip2long($network) >> (32 - $bits)) {
                return true;
            }
        }

        return false;
    }
}
