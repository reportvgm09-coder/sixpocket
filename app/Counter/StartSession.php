<?php

namespace App\Counter;

use App\Booking\Availability;
use App\Booking\BookingRules;
use App\Credit\Customers;
use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\PlaySession;
use App\Models\Station;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Starts a walk-in session on a free station, with a bill of its own.
 * Unless staff say to start anyway, it refuses when the walk-in would run
 * into a booking on the station: until its expected end, or for the
 * walk-in hold (60 minutes) when it is open-ended.
 */
final class StartSession
{
    public function handle(
        Station $station,
        User $by,
        ?string $customerName = null,
        ?CarbonInterface $expectedEnd = null,
        ?PlayerMode $mode = null,
        bool $allowClash = false,
        ?string $customerPhone = null,
        ?CarbonInterface $at = null,
    ): PlaySession {
        if ($expectedEnd && $expectedEnd->lessThanOrEqualTo(now())) {
            throw new CounterException('Pick a time later than now.');
        }

        return DB::transaction(function () use ($station, $by, $customerName, $expectedEnd, $mode, $allowClash, $customerPhone, $at) {
            $station = Locks::freeStation($station);
            if (! $allowClash) {
                self::checkClash($station, $expectedEnd, now());
            }

            $customer = filled($customerPhone) ? app(Customers::class)->forPhone($customerPhone, $customerName) : null;

            return self::begin($station, $by, $customerName, $expectedEnd, $mode, $at ?? now(), customer: $customer);
        });
    }

    /**
     * The first booking still waiting on the station that the walk-in's
     * hold overlaps, with a free station of the same game to move it to.
     */
    private static function checkClash(Station $station, ?CarbonInterface $expectedEnd, CarbonInterface $now): void
    {
        $rules = BookingRules::current();
        $holdEnd = $expectedEnd ?? $now->copy()->addMinutes($rules->walkinHoldMinutes);

        $booking = Booking::where('station_id', $station->id)->where('status', Booking::BOOKED)
            ->where('starts_at', '<', $holdEnd)
            ->where('ends_at', '>', $now)
            ->where('starts_at', '>', $now->copy()->subMinutes($rules->graceMinutes))
            ->orderBy('starts_at')->first();
        if (! $booking) {
            return;
        }

        $alternative = $station->club->stations()->where('game', $station->game)->whereKeyNot($station->id)
            ->where('active', true)->orderBy('number')->get()
            ->first(fn (Station $other) => Availability::freeStation(
                $station->club, $station->game, $other, $booking->starts_at, $booking->ends_at, $now, $booking->id,
            ));

        throw new BookingClash($booking, $alternative);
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
        ?string $bookingId = null,
        ?Customer $customer = null,
    ): PlaySession {
        $mode = $station->game === Game::Ps5 ? ($mode ?? PlayerMode::Single) : null;
        $rate = $station->rateFor($mode);
        $name = filled($customerName) ? trim($customerName) : null;
        $name ??= $customer && $customer->name !== Customer::UNNAMED ? $customer->name : null;

        $bill = Bill::create([
            'club_id' => $station->club_id,
            'customer_id' => $customer?->id,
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
