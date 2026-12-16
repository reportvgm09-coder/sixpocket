<?php

namespace App\Booking;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\Club;
use App\Sync\SyncRecorder;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Bookings nobody checked in for by their start time plus the grace period
 * become no-shows. Availability never waits for this: a booking stops
 * blocking its table at the same moment either way.
 */
final class MarkNoShows
{
    /**
     * @return int how many bookings were marked
     */
    public static function run(Club $club, CarbonInterface $now): int
    {
        $cutoff = CarbonImmutable::instance($now)->subMinutes(BookingRules::current()->graceMinutes);
        $marked = 0;

        Booking::where('club_id', $club->id)
            ->where('status', Booking::BOOKED)
            ->where('starts_at', '<=', $cutoff)
            ->orderBy('id')
            ->each(function (Booking $booking) use (&$marked) {
                // only if it is still booked: a check-in at the counter wins the race
                $changed = Booking::whereKey($booking->id)->where('status', Booking::BOOKED)->update(['status' => Booking::NO_SHOW]);
                if ($changed) {
                    $marked++;
                    // a query-builder update skips the model events, so record the change for the sync
                    SyncRecorder::resend($booking->refresh());
                    Activity::record('booking.no_show', $booking, null, ['code' => $booking->code]);
                }
            });

        return $marked;
    }
}
