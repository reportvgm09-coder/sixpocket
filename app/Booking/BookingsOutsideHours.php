<?php

namespace App\Booking;

use App\Models\Booking;
use App\Models\Club;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Upcoming bookings that no longer fit their day's hours, after the owner
 * changed them. They stay booked; the owner calls those customers.
 */
final class BookingsOutsideHours
{
    /**
     * @return Collection<int, Booking>
     */
    public static function for(Club $club, CarbonInterface $now): Collection
    {
        return Booking::where('club_id', $club->id)->where('status', Booking::BOOKED)
            ->where('starts_at', '>=', $now)->orderBy('starts_at')->with('customer', 'station')->get()
            ->filter(function (Booking $booking) use ($club) {
                $hours = OpeningHours::forDate($club, OpeningHours::businessDate($club, $booking->starts_at));

                return $hours === null
                    || $booking->starts_at->lessThan($hours['opens'])
                    || $booking->ends_at->greaterThan($hours['closes']);
            })->values();
    }
}
