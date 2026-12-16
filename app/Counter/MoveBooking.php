<?php

namespace App\Counter;

use App\Booking\Availability;
use App\Booking\BookingDetails;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Station;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Moves a booking that is still waiting to another station of the same
 * game, at the same time unless a new start is given.
 */
final class MoveBooking
{
    public function handle(Booking $booking, Station $to, User $by, CarbonInterface $now, ?CarbonInterface $startsAt = null): Booking
    {
        $booking->loadMissing('station');
        $game = $booking->station->game;
        if ($to->game !== $game || $to->club_id !== $booking->club_id) {
            throw new CounterException("A {$game->value} booking can only move to another {$game->value} table.");
        }

        return DB::transaction(function () use ($booking, $to, $by, $now, $startsAt, $game) {
            Station::whereKey([$booking->station_id, $to->id])->orderBy('id')->lockForUpdate()->get();
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->with('station', 'club')->firstOrFail();

            if ($booking->status !== Booking::BOOKED) {
                throw new CounterException('Only a booking that is still waiting can be moved.');
            }

            $start = $startsAt ?? $booking->starts_at;
            $end = $start->copy()->addMinutes($booking->minutes());
            if ($to->id === $booking->station_id && $start->equalTo($booking->starts_at)) {
                throw new CounterException("It's already on {$to->name}.");
            }
            if (! Availability::freeStation($booking->club, $game, $to, $start, $end, $now, $booking->id)) {
                throw new CounterException("{$to->name} isn't free ".BookingDetails::timeRange($start, $end).'.');
            }

            $from = $booking->station->name;
            $booking->update(['station_id' => $to->id, 'starts_at' => $start, 'ends_at' => $end]);

            Activity::record('booking.moved', $booking, $by, array_filter([
                'code' => $booking->code, 'from' => $from, 'to' => $to->name,
                'starts_at' => $startsAt ? $start->format('Y-m-d H:i') : null,
            ]));

            return $booking->fresh('station');
        });
    }
}
