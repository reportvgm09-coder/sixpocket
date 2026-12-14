<?php

namespace App\Booking;

/**
 * The club's booking rules (design, section 5.5), all in minutes except the
 * day windows. Read from config until the owner pages store them.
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
    ) {}

    public static function current(): self
    {
        $c = config('sixpocket.booking');

        return new self(
            windowDays: (int) $c['window_days'],
            staffWindowDays: (int) $c['staff_window_days'],
            stepMinutes: (int) $c['step_minutes'],
            durations: array_values(array_map('intval', $c['durations'])),
            minMinutes: (int) $c['min_minutes'],
            maxUpcomingPerPhone: (int) $c['max_upcoming_per_phone'],
            graceMinutes: (int) $c['grace_minutes'],
            walkinHoldMinutes: (int) $c['walkin_hold_minutes'],
            soonMinutes: (int) $c['soon_minutes'],
            counterDueMinutes: (int) $c['counter_due_minutes'],
        );
    }

    public function longestDuration(): int
    {
        return max($this->durations);
    }
}
