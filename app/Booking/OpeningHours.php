<?php

namespace App\Booking;

use App\Models\Club;
use App\Models\OpeningHour;
use App\Models\SpecialDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * When the club is open. A business day runs from opening to closing, even
 * when closing is after midnight: at 12:40 AM on a Friday night, "today" is
 * still Friday.
 */
final class OpeningHours
{
    /**
     * The hours of one business day, or null when the club is closed that
     * day. A special day replaces the weekday's hours.
     *
     * @return array{opens: CarbonImmutable, closes: CarbonImmutable}|null
     */
    public static function forDate(Club $club, CarbonInterface $date): ?array
    {
        $day = CarbonImmutable::parse($date->toDateString(), config('app.timezone'));

        $row = SpecialDay::where('club_id', $club->id)->whereDate('date', $day->toDateString())->first()
            ?? OpeningHour::where('club_id', $club->id)->where('weekday', $day->dayOfWeek)->first();

        if (! $row || $row->closed || ! $row->opens_at || ! $row->closes_at) {
            return null;
        }

        $opens = $day->setTimeFromTimeString($row->opens_at);
        $closes = $day->setTimeFromTimeString($row->closes_at);
        if ($closes->lessThanOrEqualTo($opens)) {
            $closes = $closes->addDay();
        }

        return ['opens' => $opens, 'closes' => $closes];
    }

    /**
     * The business day a moment belongs to: yesterday while yesterday's
     * night is still running, otherwise the calendar date.
     */
    public static function businessDate(Club $club, CarbonInterface $now): CarbonImmutable
    {
        $now = CarbonImmutable::instance($now);
        $yesterday = $now->subDay()->startOfDay();
        $hours = self::forDate($club, $yesterday);

        return $hours && $now->lessThan($hours['closes']) ? $yesterday : $now->startOfDay();
    }

    public static function isOpen(Club $club, CarbonInterface $now): bool
    {
        $hours = self::forDate($club, self::businessDate($club, $now));

        return $hours && $now->greaterThanOrEqualTo($hours['opens']) && $now->lessThan($hours['closes']);
    }

    /**
     * "Open now", or when it opens next: "Closed · opens 4 PM",
     * "Closed · opens tomorrow 11 AM" or "Closed · opens Sat 11 AM".
     */
    public static function statusLabel(Club $club, CarbonInterface $now): string
    {
        if (self::isOpen($club, $now)) {
            return 'Open now';
        }

        $now = CarbonImmutable::instance($now);
        $start = self::businessDate($club, $now);
        for ($i = 0; $i <= 7; $i++) {
            $hours = self::forDate($club, $start->addDays($i));
            if (! $hours || $hours['opens']->lessThanOrEqualTo($now)) {
                continue;
            }
            $opens = $hours['opens'];
            $time = $opens->minute ? $opens->format('g:i A') : $opens->format('g A');
            $day = match (true) {
                $opens->isSameDay($now) => '',
                $opens->isSameDay($now->addDay()) => 'tomorrow ',
                default => $opens->format('D').' ',
            };

            return "Closed · opens {$day}{$time}";
        }

        return 'Closed';
    }

    /**
     * The business dates customers can book: the one in progress and the
     * ones after it.
     *
     * @return list<CarbonImmutable>
     */
    public static function bookableDates(Club $club, CarbonInterface $now, int $days): array
    {
        $first = self::businessDate($club, $now);

        return array_map(fn (int $i) => $first->addDays($i), range(0, max(0, $days - 1)));
    }
}
