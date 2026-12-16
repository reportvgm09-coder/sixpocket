<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\PlaySession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The customer has arrived: starts the timer on the booked station, named
 * after them and at the booked rate. The expected end is the booked length
 * from now, so a late arrival still gets their full time.
 */
final class CheckInBooking
{
    public function handle(Booking $booking, User $by, CarbonInterface $now, bool $confirmNoShow = false): PlaySession
    {
        return DB::transaction(function () use ($booking, $by, $now, $confirmNoShow) {
            $station = Locks::freeStation($booking->station);
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->with('customer')->firstOrFail();

            match ($booking->status) {
                Booking::BOOKED => null,
                Booking::NO_SHOW => $confirmNoShow ?: throw new CounterException('Mark this no-show as arrived?'),
                Booking::CANCELLED => throw new CounterException('This booking was cancelled.'),
                default => throw new CounterException('This booking is already checked in.'),
            };

            $session = StartSession::begin(
                $station, $by, $booking->customer?->name, $now->copy()->addMinutes($booking->minutes()), $booking->mode, $now, $booking->id,
            );

            $booking->update(['status' => Booking::CHECKED_IN, 'checked_in_at' => $now, 'play_session_id' => $session->id]);

            Activity::record('booking.checked_in', $booking, $by, array_filter([
                'code' => $booking->code, 'after_no_show' => $confirmNoShow ?: null,
            ]));

            return $session;
        });
    }
}
