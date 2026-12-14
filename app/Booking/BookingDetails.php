<?php

namespace App\Booking;

use App\Models\Booking;
use App\Support\Money;
use Carbon\CarbonInterface;

/**
 * A booking as the customer sees it: on the confirmation, on their booking
 * page and in the WhatsApp share.
 */
final class BookingDetails
{
    public const STATUS_LABELS = [
        Booking::BOOKED => 'Booked',
        Booking::CHECKED_IN => 'Checked in',
        Booking::COMPLETED => 'Played',
        Booking::CANCELLED => 'Cancelled',
        Booking::NO_SHOW => 'Missed',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function for(Booking $booking): array
    {
        $booking->loadMissing('station', 'club');
        $date = $booking->starts_at->format('D j M');
        $time = self::timeRange($booking->starts_at, $booking->ends_at);
        $duration = self::duration($booking->minutes());
        $price = Money::format($booking->quoted_paise);
        $club = $booking->club->name;

        return [
            'code' => $booking->code,
            'url' => $booking->url(),
            'ics_url' => route('booking.ics', ['code' => $booking->code, 'k' => $booking->access_token]),
            'station' => $booking->station->name,
            'game' => $booking->station->game->value,
            'players' => $booking->mode?->label(),
            'date' => $date,
            'time' => $time,
            'when' => "{$date} · {$time}",
            'minutes' => $booking->minutes(),
            'duration' => $duration,
            'price' => $price,
            'status' => $booking->status,
            'status_label' => self::STATUS_LABELS[$booking->status] ?? ucfirst($booking->status),
            'whatsapp_text' => "Booked at {$club}: {$booking->station->name}, {$date} · {$time} ({$duration}, {$price}, pay at the club). Booking {$booking->code}: {$booking->url()}",
            'maps_url' => $booking->club->maps_url,
        ];
    }

    /**
     * "9:00–11:00 PM", or "11:30 PM–12:30 AM" across noon or midnight.
     */
    public static function timeRange(CarbonInterface $from, CarbonInterface $to): string
    {
        return $from->format('A') === $to->format('A')
            ? $from->format('g:i').'–'.$to->format('g:i A')
            : $from->format('g:i A').'–'.$to->format('g:i A');
    }

    /**
     * "1 h", "1½ h", "2 h"; other lengths as "1 h 15 min".
     */
    public static function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $rest === 0 => "{$hours} h",
            $rest === 30 => "{$hours}½ h",
            $hours === 0 => "{$rest} min",
            default => "{$hours} h {$rest} min",
        };
    }
}
