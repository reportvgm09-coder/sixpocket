<?php

namespace App\Counter;

use App\Billing\Segment;
use App\Billing\TimeCharge;
use App\Booking\BookingRules;
use App\Models\Club;
use App\Models\PlaySession;
use App\Models\SessionSegment;
use Carbon\CarbonInterface;

/**
 * The time lines for a session, as if it stopped at a given moment. Used to
 * write the bill at Stop and to show the running bill before it.
 */
final class SessionCharges
{
    /**
     * A session that plays a booking is charged at least the booked time.
     * Parts that come to no minutes (a switch or move in the last half
     * minute) are left out.
     *
     * @return list<array{segment: SessionSegment, description: string, minutes: int, amount_paise: int}>
     */
    public static function lines(PlaySession $session, CarbonInterface $until): array
    {
        $segments = $session->segments()->with('station')->get();
        $charges = TimeCharge::lines(
            $segments->map(fn (SessionSegment $s) => new Segment(
                $s->rate_paise_per_hour, $s->started_at, $s->ended_at ?? $until, $s->label(),
            ))->all(),
            max(BookingRules::for(Club::findOrFail($session->club_id))->billingMinimumMinutes, $session->booking?->minutes() ?? 0),
        );

        $lines = [];
        foreach ($segments as $i => $segment) {
            if ($charges[$i]['minutes'] === 0) {
                continue;
            }
            $lines[] = [
                'segment' => $segment,
                'description' => "{$charges[$i]['label']} · {$charges[$i]['minutes']} min",
                'minutes' => $charges[$i]['minutes'],
                'amount_paise' => $charges[$i]['amount_paise'],
            ];
        }

        return $lines;
    }
}
