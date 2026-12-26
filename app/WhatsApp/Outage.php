<?php

namespace App\WhatsApp;

use Illuminate\Support\Facades\Cache;

/**
 * Remembers for two minutes that WhatsApp isn't taking messages, so the
 * login page can say so instead of leaving people waiting for a code.
 */
final class Outage
{
    private const KEY = 'whatsapp:down';

    public static function noticed(): void
    {
        Cache::put(self::KEY, true, 120);
    }

    public static function now(): bool
    {
        return Cache::has(self::KEY);
    }
}
