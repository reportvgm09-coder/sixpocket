<?php

namespace App\Reports;

use App\Models\Club;
use Carbon\CarbonInterface;

/**
 * The banner on money pages (admin design, 5): bills paid on the club PC
 * reach the website only when it syncs, so say when it last did.
 */
final class PcFreshness
{
    /** How long the PC can go quiet before money pages warn. */
    public const SECONDS = 60;

    public static function notice(Club $club, CarbonInterface $now): ?string
    {
        $hub = $club->hub()->first();
        if (! $hub) {
            return null;
        }

        if (! $hub->caught_up_at) {
            return "The club PC hasn't sent its records yet. Takings will appear when it's back online.";
        }

        if ($hub->caught_up_at->greaterThan($now->copy()->subSeconds(self::SECONDS))) {
            return null;
        }

        $at = $hub->caught_up_at->setTimezone(config('app.timezone'));
        $when = $at->format('g:i A').($at->isSameDay($now) ? '' : ' on '.$at->format('j M'));

        return "The club PC last sent its records at {$when}. Takings after that will appear when it's back online.";
    }
}
