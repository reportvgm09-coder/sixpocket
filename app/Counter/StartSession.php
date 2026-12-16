<?php

namespace App\Counter;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\PlaySession;
use App\Models\Station;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Starts a walk-in session on a free station, with a bill of its own.
 */
final class StartSession
{
    public function handle(
        Station $station,
        User $by,
        ?string $customerName = null,
        ?CarbonInterface $expectedEnd = null,
        ?PlayerMode $mode = null,
    ): PlaySession {
        if ($expectedEnd && $expectedEnd->lessThanOrEqualTo(now())) {
            throw new CounterException('Pick a time later than now.');
        }

        return DB::transaction(fn () => self::begin(
            Locks::freeStation($station), $by, $customerName, $expectedEnd, $mode, now(),
        ));
    }

    /**
     * Opens the bill and the session on a station already locked and checked
     * by Locks::freeStation, inside the caller's transaction. Check-in uses
     * it too, with the booking the session plays.
     */
    public static function begin(
        Station $station,
        User $by,
        ?string $customerName,
        ?CarbonInterface $expectedEnd,
        ?PlayerMode $mode,
        CarbonInterface $now,
        ?int $bookingId = null,
    ): PlaySession {
        $mode = $station->game === Game::Ps5 ? ($mode ?? PlayerMode::Single) : null;
        $rate = $station->rateFor($mode);
        $name = filled($customerName) ? trim($customerName) : null;

        $bill = Bill::create([
            'club_id' => $station->club_id,
            'customer_name' => $name,
            'status' => Bill::OPEN,
            'opened_by' => $by->id,
        ]);

        $session = PlaySession::create([
            'club_id' => $station->club_id,
            'station_id' => $station->id,
            'bill_id' => $bill->id,
            'booking_id' => $bookingId,
            'customer_name' => $name,
            'started_at' => $now,
            'expected_end_at' => $expectedEnd,
            'started_by' => $by->id,
        ]);

        $session->segments()->create([
            'station_id' => $station->id,
            'mode' => $mode,
            'rate_paise_per_hour' => $rate->paise_per_hour,
            'tax_category_id' => $rate->tax_category_id,
            'started_at' => $now,
        ]);

        Activity::record('session.started', $session, $by, array_filter([
            'station' => $station->name, 'mode' => $mode?->value, 'customer' => $name,
        ]));

        return $session;
    }
}
