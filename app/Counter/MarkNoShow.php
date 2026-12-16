<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\User;

/**
 * Staff mark a no-show before the grace period runs out, once the start
 * time has passed. Before then it's a cancellation, not a no-show: no-shows
 * count against the customer's number.
 */
final class MarkNoShow
{
    public function handle(Booking $booking, User $by): void
    {
        if (now()->lessThan($booking->starts_at)) {
            throw new CounterException("It isn't {$booking->starts_at->format('g:i A')} yet. If they aren't coming, cancel the booking instead.");
        }

        $marked = Booking::whereKey($booking->id)->where('status', Booking::BOOKED)->update(['status' => Booking::NO_SHOW]);
        if (! $marked) {
            throw new CounterException('Only a booking that is still waiting can be marked as a no-show.');
        }

        Activity::record('booking.no_show', $booking, $by, ['code' => $booking->code, 'early' => true]);
    }
}
