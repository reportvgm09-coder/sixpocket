<?php

namespace App\WhatsApp;

use App\Booking\BookingDetails;
use App\Booking\BookingRules;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Message;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Sends the message a booking's customer is due, if any. It is claimed
 * under a lock first, so two processes never send it twice.
 */
final class SendBookingMessage
{
    private const RETRY_MINUTES = 15;

    private const LOST_MINUTES = 5;

    public function __construct(private readonly WhatsApp $whatsapp) {}

    public function handle(Booking $booking, CarbonInterface $now): void
    {
        if (! $this->whatsapp->ready()) {
            return;
        }

        $claimed = DB::transaction(function () use ($booking, $now) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()
                ->with('messages', 'customer.memberships', 'club', 'station')->first();
            $kind = $booking ? DueMessage::for($booking, $now) : null;

            return $kind ? $this->claim($booking, $kind, $now) : null;
        });
        if (! $claimed) {
            return;
        }

        [$message, $booking] = $claimed;
        try {
            $id = $this->whatsapp->send($booking->customer->phone, self::template($booking, $message->kind), $message->id);
        } catch (SendFailed $e) {
            $again = $e->kind === SendFailed::RETRY
                && $message->created_at->greaterThan($now->copy()->subMinutes(self::RETRY_MINUTES));
            $message->update(['status' => $again ? Message::RETRY : Message::FAILED, 'reason' => $e->reason]);

            return;
        }

        $message->update(['wa_id' => $id, 'reason' => null]);
        // WhatsApp's report may have come first: that one stands.
        Message::whereKey($message->id)->where('status', Message::SENDING)->update(['status' => Message::SENT]);
    }

    /** Closes messages whose sending was cut short, or that ran out of time. */
    public static function giveUp(CarbonInterface $now): void
    {
        Message::where('status', Message::SENDING)->where('sent_at', '<', $now->copy()->subMinutes(self::LOST_MINUTES))
            ->update(['status' => Message::FAILED, 'reason' => SendFailed::NO_ANSWER]);
        Message::where('status', Message::RETRY)->where('created_at', '<', $now->copy()->subMinutes(self::RETRY_MINUTES))
            ->update(['status' => Message::FAILED]);
    }

    /**
     * @return ?array{Message, Booking} null when there is nothing to send
     */
    private function claim(Booking $booking, string $kind, CarbonInterface $now): ?array
    {
        $since = $booking->club->{"wa_{$kind}_since"};
        $on = $since !== null && $booking->created_at->greaterThanOrEqualTo($since);

        $message = $booking->messages->first(fn (Message $m) => $m->status === Message::RETRY && $m->kind === $kind)
            ?? new Message(['club_id' => $booking->club_id, 'booking_id' => $booking->id, 'kind' => $kind]);
        $message->fill([
            'station_id' => $booking->station_id,
            'starts_at' => $booking->starts_at,
            'status' => $on ? Message::SENDING : Message::SKIPPED,
            'sent_at' => $now,
        ])->save();

        return $on ? [$message, $booking] : null;
    }

    private static function template(Booking $booking, string $kind): Template
    {
        $name = self::greeting($booking);
        $table = $booking->station->name;
        $when = $booking->starts_at->format('D j M').', '
            .str_replace('–', ' to ', BookingDetails::timeRange($booking->starts_at, $booking->ends_at));
        $link = $booking->code.'?k='.$booking->access_token;

        return match ($kind) {
            Message::BOOKED => Template::confirmed($name, $booking->code, $table, $when, Money::format($booking->quoted_paise), BookingRules::for($booking->club)->graceMinutes, $link),
            Message::REMINDER => Template::reminder($name, $booking->starts_at->format('g:i A'), $table, $when, $link),
            Message::CHANGED => Template::changed($name, $booking->code, $table, $when, $link),
            Message::CANCELLED => Template::cancelled($name, $booking->code, $table, $when),
        };
    }

    /**
     * Anyone can type a name for someone else's number, so only what looks
     * like a name is passed on: no digits, links or long text.
     */
    private static function greeting(Booking $booking): string
    {
        $customer = $booking->customer;
        $name = $customer->isMember($booking->club_id) ? $customer->name : $booking->customerName();
        $looksLikeOne = mb_strlen($name) <= 25 && preg_match("/^(?:[\p{L}\p{M} '’-]|\.(?= |$))+$/u", $name) === 1;

        return $looksLikeOne && $name !== Customer::UNNAMED ? $name : 'there';
    }
}
