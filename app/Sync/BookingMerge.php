<?php

namespace App\Sync;

/**
 * The one rule both sides use when the PC and the website changed the same
 * booking (local hub design, section 10), so they always end up agreeing.
 */
final class BookingMerge
{
    public const RANK = ['booked' => 0, 'no_show' => 1, 'cancelled' => 2, 'checked_in' => 3, 'completed' => 4];

    /** Columns that belong to a status and travel with it. */
    public const STATUS_COLUMNS = ['status', 'checked_in_at', 'cancelled_at', 'cancel_reason', 'cancelled_by', 'play_session_id'];

    /** Only the counter moves a booking, so the PC's copy wins for these. */
    public const PLACE_COLUMNS = ['station_id', 'starts_at', 'ends_at'];

    /**
     * @param  array<string, mixed>|null  $local  the booking as this side has it
     * @param  array<string, mixed>  $incoming  the booking as the other side sent it
     * @param  bool  $incomingFromHub  true when the PC sent it (applied on the website)
     * @return array<string, mixed>
     */
    public static function merge(?array $local, array $incoming, bool $incomingFromHub): array
    {
        if ($local === null) {
            return $incoming;
        }

        $merged = $local + $incoming;

        if (self::rank($incoming['status'] ?? null) > self::rank($local['status'] ?? null)) {
            foreach (self::STATUS_COLUMNS as $column) {
                if (array_key_exists($column, $incoming)) {
                    $merged[$column] = $incoming[$column];
                }
            }
        }

        if ($incomingFromHub) {
            foreach (self::PLACE_COLUMNS as $column) {
                if (array_key_exists($column, $incoming)) {
                    $merged[$column] = $incoming[$column];
                }
            }
        }

        return $merged;
    }

    private static function rank(?string $status): int
    {
        return self::RANK[$status] ?? -1;
    }
}
