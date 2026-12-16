<?php

namespace App\Hub;

use App\Models\Club;
use Carbon\CarbonInterface;

/**
 * Pairing a new PC, or removing the current one, loses whatever the current
 * PC hasn't sent yet. Warn when it reports changes waiting, or when it was in
 * contact in the last 10 minutes and could still be working.
 */
final class ReplaceWarning
{
    public const RECENT_MINUTES = 10;

    public static function check(Club $club, CarbonInterface $now): void
    {
        $hub = $club->hub()->first();

        if ($hub && ($hub->pending > 0 || ($hub->last_seen_at && $hub->last_seen_at->gt($now->copy()->subMinutes(self::RECENT_MINUTES))))) {
            throw new HubException("The old PC still has {$hub->pending} changes to send. Pairing now loses them.");
        }
    }
}
