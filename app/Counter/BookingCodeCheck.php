<?php

namespace App\Counter;

use App\Models\Booking;
use App\Models\Station;
use Carbon\CarbonInterface;

/**
 * Finds the booking a customer's code belongs to, and says in plain words
 * when it can't be used on this table.
 */
final class BookingCodeCheck
{
    public function find(Station $station, string $typed, CarbonInterface $now): Booking
    {
        $code = strtoupper((string) preg_replace('/[\s\-]+/', '', $typed));
        if (strlen($code) === 6 && str_starts_with($code, 'SP')) {
            $code = substr($code, 2);
        }

        $booking = preg_match('/^[A-Z0-9]{4}$/', $code)
            ? Booking::where('club_id', $station->club_id)->where('code', "SP-{$code}")->with('station', 'club')->first()
            : null;
        if (! $booking) {
            throw new CounterException('That code isn’t right.');
        }
        if ($booking->status === Booking::CANCELLED) {
            throw new CounterException('That booking was cancelled.');
        }
        if (! in_array($booking->status, [Booking::BOOKED, Booking::NO_SHOW], true)) {
            throw new CounterException('That code has already been used.');
        }

        $today = CheckInBooking::isToday($booking, $now);
        if ($booking->station_id !== $station->id || ! $today) {
            throw new CounterException("That code is for {$booking->station->name}"
                .($today ? '' : ' on '.$booking->starts_at->format('D j M')).' at '.$booking->starts_at->format('g:i A').'.');
        }

        return $booking;
    }
}
