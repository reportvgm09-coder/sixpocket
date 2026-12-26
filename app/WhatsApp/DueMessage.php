<?php

namespace App\WhatsApp;

use App\Models\Booking;
use App\Models\Message;
use Carbon\CarbonInterface;

/**
 * Which message a booking's customer is due, from comparing the booking
 * with what they were last told. Where a change came from doesn't matter.
 */
final class DueMessage
{
    /** A booking being moved about is left to settle first. */
    private const STILL_SECONDS = 60;

    public static function for(Booking $booking, CarbonInterface $now): ?string
    {
        $customer = $booking->customer;
        if ($now->greaterThanOrEqualTo($booking->starts_at) || ! $booking->whatsapp
            || $customer?->phone === null || $customer->messages_stopped_at !== null) {
            return null;
        }

        $messages = $booking->messages;
        if ($messages->contains('status', Message::SENDING)) {
            return null;
        }
        // One waiting to be tried again hasn't told them anything yet.
        $told = $messages->where('status', '!=', Message::RETRY)
            ->sortBy(fn (Message $m) => $m->sent_at->getTimestamp().$m->id);

        if ($booking->status === Booking::CANCELLED && $booking->cancelled_by !== null) {
            return $told->isNotEmpty() && ! $told->contains('kind', Message::CANCELLED) ? Message::CANCELLED : null;
        }
        if ($booking->status !== Booking::BOOKED) {
            return null;
        }

        $last = $told->last();
        if (! $last) {
            return Message::BOOKED;
        }
        if ($last->station_id !== $booking->station_id || ! $last->starts_at->equalTo($booking->starts_at)) {
            return $booking->updated_at->lessThanOrEqualTo($now->copy()->subSeconds(self::STILL_SECONDS)) ? Message::CHANGED : null;
        }

        return self::reminderDue($booking, $told, $now) ? Message::REMINDER : null;
    }

    private static function reminderDue(Booking $booking, $told, CarbonInterface $now): bool
    {
        $start = $booking->starts_at;

        return $now->greaterThanOrEqualTo($start->subHours(2)) && $now->lessThan($start->subHour())
            && $booking->created_at->lessThanOrEqualTo($start->subHours(3))
            && ! $told->contains(fn (Message $m) => $m->kind === Message::REMINDER && $m->starts_at->equalTo($start))
            && ! $told->contains(fn (Message $m) => $m->status !== Message::SKIPPED && $m->sent_at->greaterThan($now->copy()->subHour()));
    }
}
