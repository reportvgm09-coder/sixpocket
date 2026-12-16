<?php

namespace App\Booking;

use App\Hub\TodayPause;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a booking and frees its slot at once. A customer can cancel
 * until the start time; staff can cancel any booking that hasn't been
 * checked in, including a no-show.
 */
final class CancelBooking
{
    public function handle(Booking $booking, CarbonInterface $now, ?User $by = null, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($booking, $now, $by, $reason) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($booking->status === Booking::CANCELLED) {
                throw BookingException::invalid(null, 'This booking is already cancelled.');
            }
            if (in_array($booking->status, [Booking::CHECKED_IN, Booking::COMPLETED], true)) {
                throw BookingException::invalid(null, "This booking is checked in. Stop the table's session instead.");
            }
            if (! $by && ($booking->status !== Booking::BOOKED || $now->greaterThanOrEqualTo($booking->starts_at))) {
                throw BookingException::invalid(null, "This booking has started, so it can't be cancelled here. Please call us.");
            }
            // The club PC may already be holding the table for it: staff decide.
            if (! $by && self::pausedFor($booking, $now)) {
                throw BookingException::invalid(null, TodayPause::CANCEL);
            }

            $reason = filled($reason) ? trim($reason) : null;
            $booking->update([
                'status' => Booking::CANCELLED,
                'cancelled_at' => $now,
                'cancel_reason' => $reason,
                'cancelled_by' => $by?->id,
            ]);

            Activity::record('booking.cancelled', $booking, $by, array_filter([
                'code' => $booking->code, 'by' => $by ? 'staff' : 'customer', 'reason' => $reason,
            ]));

            return $booking;
        });
    }

    /**
     * Whether a customer's cancel of this booking waits for the club PC.
     */
    public static function pausedFor(Booking $booking, CarbonInterface $now): bool
    {
        $club = $booking->club;

        return TodayPause::covers($club, OpeningHours::businessDate($club, $booking->starts_at), $now);
    }
}
