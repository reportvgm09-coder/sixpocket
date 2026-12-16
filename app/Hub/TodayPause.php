<?php

namespace App\Hub;

use App\Booking\OpeningHours;
use App\Models\Club;
use Carbon\CarbonInterface;

/**
 * While the club is open and the website hasn't heard from the club PC for a
 * minute, the website can't see walk-ins, so it stops taking online bookings
 * for today. Later days stay open: walk-ins only affect today.
 */
final class TodayPause
{
    public const MESSAGE = "We can't take online bookings for today right now. Call or WhatsApp the club.";

    public const CANCEL = "Call the club to cancel today's booking.";

    public static function active(Club $club, CarbonInterface $now): bool
    {
        $hub = $club->hub()->first();
        if ($hub === null || ! OpeningHours::isOpen($club, $now)) {
            return false;
        }

        // Only the website's own clock decides: caught_up_at is set by it.
        return $hub->caught_up_at === null
            || $hub->caught_up_at->lessThan($now->copy()->subSeconds((int) config('sixpocket.hub.pause_after_seconds')));
    }

    /**
     * Whether a start belonging to this business day is paused right now.
     */
    public static function covers(Club $club, CarbonInterface $day, CarbonInterface $now): bool
    {
        return $day->isSameDay(OpeningHours::businessDate($club, $now)) && self::active($club, $now);
    }
}
