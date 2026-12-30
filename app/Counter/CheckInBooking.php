<?php

namespace App\Counter;

use App\Booking\OpeningHours;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\PlaySession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The customer has arrived: starts the timer on the booked station, named
 * after them and at the booked rate. The expected end is the booked length
 * from now, so a late arrival still gets their full time. Only a booking
 * for today's business day can be checked in.
 */
final class CheckInBooking
{
    public function handle(Booking $booking, User $by, CarbonInterface $now, bool $confirmNoShow = false, ?PlayerMode $mode = null): PlaySession
    {
        return DB::transaction(function () use ($booking, $by, $now, $confirmNoShow, $mode) {
            $station = Locks::freeStation($booking->station);
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->with('customer', 'club')->firstOrFail();

            match ($booking->status) {
                Booking::BOOKED => null,
                Booking::NO_SHOW => $confirmNoShow ?: throw new CounterException('Mark this no-show as arrived?'),
                Booking::CANCELLED => throw new CounterException('This booking was cancelled.'),
                default => throw new CounterException('This booking is already checked in.'),
            };
            if (! self::isToday($booking, $now)) {
                throw new CounterException("This booking is for {$booking->starts_at->format('D j M \a\t g:i A')}. Check it in on the day.");
            }

            // The counter shows the number of someone without a name; their bill doesn't.
            $known = $booking->customer && $booking->customer->name !== Customer::UNNAMED ? $booking->customer->name : null;
            $session = StartSession::begin(
                $station, $by, $booking->guest_name ?? $known, $now->copy()->addMinutes($booking->minutes()), $mode ?? $booking->mode, $now, $booking->id,
                // no number left once someone's details are deleted
                $booking->customer?->phone ? $booking->customer : null,
            );

            $booking->update(['status' => Booking::CHECKED_IN, 'checked_in_at' => $now, 'play_session_id' => $session->id]);

            Activity::record('booking.checked_in', $booking, $by, array_filter([
                'code' => $booking->code, 'after_no_show' => $confirmNoShow ?: null,
            ]));

            return $session;
        });
    }

    /**
     * Whether the booking falls in the business day in progress (a 12:30 AM
     * booking belongs to the night before).
     */
    public static function isToday(Booking $booking, CarbonInterface $now): bool
    {
        $club = $booking->club;

        return OpeningHours::businessDate($club, $booking->starts_at)->equalTo(OpeningHours::businessDate($club, $now));
    }
}
