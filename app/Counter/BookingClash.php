<?php

namespace App\Counter;

use App\Models\Booking;
use App\Models\Station;

/**
 * A walk-in would run into a booking on the same station. Carries the
 * booking, and a station of the same game that is free for the booking's
 * whole time, if there is one, so staff can move the booking there.
 */
final class BookingClash extends CounterException
{
    public function __construct(
        public readonly Booking $booking,
        public readonly ?Station $alternative,
    ) {
        $booking->loadMissing('station', 'customer');
        parent::__construct(($booking->customer?->name ?? 'A customer')." has booked {$booking->station->name} at {$booking->starts_at->format('g:i A')}.");
    }
}
