<?php

namespace App\Hub;

use App\Booking\OpeningHours;
use App\Models\Club;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What the counter on the club PC may do while the website can't see it.
 */
final class OfflineLimits
{
    /**
     * A block made offline ends at today's closing time at the latest: the
     * website goes on taking bookings for later days and can't see the block.
     *
     * @return array{until: CarbonImmutable, clamped: bool}
     */
    public static function blockUntil(Club $club, ?CarbonInterface $until, CarbonInterface $now): array
    {
        $day = OpeningHours::businessDate($club, $now);
        // On a closed day nobody can book today, so the day's end will do.
        $closing = OpeningHours::forDate($club, $day)['closes'] ?? $day->addDay()->startOfDay();

        if ($until !== null && CarbonImmutable::instance($until)->lessThanOrEqualTo($closing)) {
            return ['until' => CarbonImmutable::instance($until), 'clamped' => false];
        }

        return ['until' => $closing, 'clamped' => true];
    }
}
