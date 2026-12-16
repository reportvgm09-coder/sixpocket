<?php

namespace App\Booking;

use App\Enums\Game;
use App\Models\Booking;
use App\Models\Club;
use App\Models\PlaySession;
use App\Models\Station;
use App\Models\StationBlock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Which times a station is free. This is the only place availability is
 * worked out: the website, the counter and every booking write ask here.
 *
 * A station is busy over [start, end) for (design, section 6.1):
 * - a booking not yet checked in, until its start plus the grace period;
 * - a running session, until its expected end, or now plus the walk-in
 *   hold when it has none or has run past it;
 * - a block, until its end (or for good when it has none);
 * - being switched off.
 */
final class Availability
{
    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public static function busy(Station $station, CarbonInterface $from, CarbonInterface $to, CarbonInterface $now, ?string $ignoreBookingId = null): array
    {
        return self::busyByStation(collect([$station]), $from, $to, $now, $ignoreBookingId)[$station->id];
    }

    /**
     * The start times worth showing on a business date: later than now, on
     * the step from opening, with at least the shortest booking free on the
     * station (or on any active station of the game when none is given).
     *
     * @return list<array{at: CarbonImmutable, max_minutes: int, after_midnight: bool}>
     */
    public static function startTimes(Club $club, Game $game, ?Station $station, CarbonInterface $date, CarbonInterface $now): array
    {
        $hours = OpeningHours::forDate($club, $date);
        if (! $hours) {
            return [];
        }

        $rules = BookingRules::current();
        $now = CarbonImmutable::instance($now);
        $stations = self::candidates($club, $game, $station);
        $busy = self::busyByStation($stations, $hours['opens'], $hours['closes'], $now);

        $times = [];
        for ($at = $hours['opens']; $at->addMinutes($rules->minMinutes)->lessThanOrEqualTo($hours['closes']); $at = $at->addMinutes($rules->stepMinutes)) {
            if ($at->lessThanOrEqualTo($now)) {
                continue;
            }

            $longest = $stations->max(fn (Station $s) => self::freeRun($busy[$s->id], $at, $hours['closes'])) ?? 0;
            if ($longest >= $rules->minMinutes) {
                $times[] = [
                    'at' => $at,
                    'max_minutes' => min($longest, $rules->longestDuration()),
                    'after_midnight' => ! $at->isSameDay($hours['opens']),
                ];
            }
        }

        return $times;
    }

    /**
     * The station to book for a range: the one asked for, or the
     * lowest-numbered active station of the game, provided it is free for
     * the whole range and the range sits inside that business day's hours.
     */
    public static function freeStation(Club $club, Game $game, ?Station $station, CarbonInterface $start, CarbonInterface $end, CarbonInterface $now, ?string $ignoreBookingId = null): ?Station
    {
        $hours = OpeningHours::forDate($club, OpeningHours::businessDate($club, $start));
        if (! $hours || $start->lessThan($hours['opens']) || $end->greaterThan($hours['closes'])) {
            return null;
        }
        if ($station && $station->game !== $game) {
            return null;
        }

        $stations = self::candidates($club, $game, $station);
        $busy = self::busyByStation($stations, $start, $end, $now, $ignoreBookingId);

        return $stations->first(fn (Station $s) => ! array_filter(
            $busy[$s->id],
            fn (array $range) => $range[0]->lessThan($end) && $range[1]->greaterThan($start),
        ));
    }

    /**
     * The booking lengths that fit in a free run of this many minutes.
     *
     * @return list<int>
     */
    public static function durationsFor(int $maxMinutes): array
    {
        $rules = BookingRules::current();

        return array_values(array_filter($rules->durations, fn (int $d) => $d >= $rules->minMinutes && $d <= $maxMinutes));
    }

    /**
     * @return Collection<int, Station>
     */
    private static function candidates(Club $club, Game $game, ?Station $station): Collection
    {
        return $station
            ? collect([$station])
            : $club->stations()->where('game', $game)->where('active', true)->orderBy('number')->get();
    }

    /**
     * Minutes a station stays free from a moment, up to a limit; 0 when the
     * moment itself is busy.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $busy
     */
    private static function freeRun(array $busy, CarbonImmutable $at, CarbonImmutable $limit): int
    {
        $until = $limit;
        foreach ($busy as [$from, $to]) {
            if ($from->lessThanOrEqualTo($at) && $to->greaterThan($at)) {
                return 0;
            }
            if ($from->greaterThan($at) && $from->lessThan($until)) {
                $until = $from;
            }
        }

        return (int) round($at->diffInMinutes($until));
    }

    /**
     * Busy ranges overlapping a window, per station id, sorted by start.
     *
     * @param  Collection<int, Station>  $stations
     * @return array<int, list<array{0: CarbonImmutable, 1: CarbonImmutable}>>
     */
    private static function busyByStation(Collection $stations, CarbonInterface $from, CarbonInterface $to, CarbonInterface $now, ?string $ignoreBookingId = null): array
    {
        $rules = BookingRules::current();
        $from = CarbonImmutable::instance($from);
        $to = CarbonImmutable::instance($to);
        $now = CarbonImmutable::instance($now);
        $forever = $to->addYears(10);
        $ids = $stations->pluck('id')->all();
        $busy = array_fill_keys($ids, []);

        foreach ($stations as $station) {
            if (! $station->active) {
                $busy[$station->id][] = [$from, $forever];
            }
        }

        Booking::whereIn('station_id', $ids)
            ->where('status', Booking::BOOKED)
            ->where('starts_at', '<', $to)
            ->where('ends_at', '>', $from)
            ->where('starts_at', '>', $now->subMinutes($rules->graceMinutes))
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->get()
            ->each(function (Booking $b) use (&$busy) {
                $busy[$b->station_id][] = [$b->starts_at, $b->ends_at];
            });

        PlaySession::whereIn('station_id', $ids)->whereNull('ended_at')->get()
            ->each(function (PlaySession $s) use (&$busy, $now, $rules) {
                $end = $s->expected_end_at && $s->expected_end_at->greaterThan($now)
                    ? $s->expected_end_at
                    : $now->addMinutes($rules->walkinHoldMinutes);
                $busy[$s->station_id][] = [$s->started_at, $end];
            });

        StationBlock::whereIn('station_id', $ids)
            ->where('starts_at', '<', $to)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $from))
            ->get()
            ->each(function (StationBlock $b) use (&$busy, $forever) {
                $busy[$b->station_id][] = [CarbonImmutable::instance($b->starts_at), $b->ends_at ? CarbonImmutable::instance($b->ends_at) : $forever];
            });

        foreach ($busy as &$ranges) {
            usort($ranges, fn (array $a, array $b) => $a[0] <=> $b[0]);
        }

        return $busy;
    }
}
