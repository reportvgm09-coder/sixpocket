<?php

namespace App\Reports;

use App\Booking\OpeningHours;
use App\Models\Club;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * A run of business days (admin design, 11): each day runs from the last
 * night's closing to its own night's closing, so a bill paid at 12:30 AM
 * belongs to the evening before.
 */
final class DayRange
{
    /** @var array<string, ?CarbonImmutable> each calendar date's closing time, null when closed */
    private array $closes = [];

    private function __construct(
        public readonly Club $club,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        array $closes,
    ) {
        $this->closes = $closes;
    }

    /**
     * From the first day's start (the night before's closing, or midnight)
     * to the last day's end (its closing past midnight, or midnight).
     */
    public static function of(Club $club, CarbonInterface $from, CarbonInterface $to): self
    {
        $from = self::date($from);
        $to = self::date($to);
        if ($to->lessThan($from)) {
            throw new InvalidArgumentException('The range ends before it starts.');
        }

        $closes = [];
        for ($day = $from->subDay(); $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $closes[$day->toDateString()] = OpeningHours::forDate($club, $day)['closes'] ?? null;
        }

        $nightBefore = $closes[$from->subDay()->toDateString()];
        $start = $nightBefore && $nightBefore->greaterThan($from) ? $nightBefore : $from;
        $lastNight = $closes[$to->toDateString()];
        $end = $lastNight && $lastNight->greaterThan($to->addDay()) ? $lastNight : $to->addDay();

        return new self($club, $from, $to, $start, $end, $closes);
    }

    /**
     * The business day (Y-m-d) a moment belongs to.
     */
    public function dayOf(CarbonInterface $at): string
    {
        $at = CarbonImmutable::instance($at)->setTimezone(config('app.timezone'));
        $yesterday = $at->subDay()->startOfDay();
        $key = $yesterday->toDateString();
        if (! array_key_exists($key, $this->closes)) {
            $this->closes[$key] = OpeningHours::forDate($this->club, $yesterday)['closes'] ?? null;
        }

        $closes = $this->closes[$key];

        return $closes && $at->lessThan($closes) ? $key : $at->toDateString();
    }

    /**
     * @return list<string> every day of the range, Y-m-d
     */
    public function days(): array
    {
        $days = [];
        for ($day = $this->from; $day->lessThanOrEqualTo($this->to); $day = $day->addDay()) {
            $days[] = $day->toDateString();
        }

        return $days;
    }

    private static function date(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::parse($at->toDateString(), config('app.timezone'));
    }
}
