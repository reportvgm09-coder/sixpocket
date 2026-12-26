<?php

namespace App\Members;

use Illuminate\Support\Facades\Cache;

/**
 * Remembers for two minutes that the SMS service isn't sending, so the
 * login page can say so instead of leaving people waiting for a code.
 */
final class CodesDown
{
    private const KEY = 'member-codes:down';

    public static function noticed(): void
    {
        Cache::put(self::KEY, true, 120);
    }

    public static function now(): bool
    {
        return Cache::has(self::KEY);
    }
}
