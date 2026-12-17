<?php

namespace App\Booking;

use App\Models\Club;

/**
 * The club's booking rules (design, section 5.5), all in minutes except the
 * day windows. The owner sets most of them (stored on the club); the start
 * time step and the map and counter look-ahead stay in config.
 */
final readonly class BookingRules
{
    /**
     * @param  list<int>  $durations
     */
    public function __construct(
        public int $windowDays,
        public int $staffWindowDays,
        public int $stepMinutes,
        public array $durations,
        public int $minMinutes,
        public int $maxUpcomingPerPhone,
        public int $graceMinutes,
        public int $walkinHoldMinutes,
        public int $soonMinutes,
        public int $counterDueMinutes,
        public int $billingMinimumMinutes,
    ) {}

    public static function current(): self
    {
        return self::for(Club::current());
    }

    public static function for(Club $club): self
    {
        $c = config('sixpocket.booking');

        return new self(
            windowDays: (int) $club->window_days,
            staffWindowDays: (int) $club->staff_window_days,
            stepMinutes: (int) $c['step_minutes'],
            durations: self::parseDurations((string) $club->durations),
            minMinutes: (int) $club->min_minutes,
            maxUpcomingPerPhone: (int) $club->max_upcoming_per_phone,
            graceMinutes: (int) $club->grace_minutes,
            walkinHoldMinutes: (int) $club->walkin_hold_minutes,
            soonMinutes: (int) $c['soon_minutes'],
            counterDueMinutes: (int) $c['counter_due_minutes'],
            billingMinimumMinutes: (int) $club->billing_minimum_minutes,
        );
    }

    /**
     * "60,90,120" as minutes, shortest first.
     *
     * @return list<int>
     */
    public static function parseDurations(string $stored): array
    {
        $minutes = array_map('intval', array_filter(explode(',', $stored), 'ctype_digit'));
        sort($minutes);

        return array_values(array_unique($minutes));
    }

    public function longestDuration(): int
    {
        return max($this->durations);
    }
}
