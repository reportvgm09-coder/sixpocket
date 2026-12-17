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

    /**
     * Why the club is closed on a special day ("Closed for Diwali"), when
     * the owner wrote it.
     */
    public static function closedNote(Club $club, CarbonInterface $date): ?string
    {
        $note = SpecialDay::where('club_id', $club->id)->whereDate('date', $date->toDateString())
            ->where('closed', true)->value('note');

        return filled($note) ? $note : null;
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

    /**
     * The usual week in words, Monday first, with days that share hours
     * grouped: "Open daily 11 AM – 1 AM", or "Mon 11 AM – 1 AM",
     * "Tue closed", "Wed–Fri 11 AM – 1 AM".
     *
     * @return list<string>
     */
    public static function summary(Club $club): array
    {
        $groups = [];
        foreach (self::week($club) as $weekday => $hours) {
            $text = $hours ? self::clock($hours[0]).' – '.self::clock($hours[1]) : 'closed';
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last]['text'] === $text) {
                $groups[$last]['to'] = $weekday;
            } else {
                $groups[] = ['from' => $weekday, 'to' => $weekday, 'text' => $text];
            }
        }

        if (count($groups) === 1) {
            return [$groups[0]['text'] === 'closed' ? 'Hours coming soon' : 'Open daily '.$groups[0]['text']];
        }

        $day = fn (int $weekday) => CarbonImmutable::now()->startOfWeek(CarbonInterface::SUNDAY)->addDays($weekday)->format('D');

        return array_map(
            fn (array $g) => $day($g['from']).($g['from'] !== $g['to'] ? '–'.$day($g['to']) : '').' '.$g['text'],
            $groups,
        );
    }

    /**
     * The usual week for search engines (schema.org openingHours), such as
     * "Mo 11:00-01:00". Closed days are left out.
     *
     * @return list<string>
     */
    public static function schemaOrg(Club $club): array
    {
        $lines = [];
        foreach (self::week($club) as $weekday => $hours) {
            if ($hours) {
                $lines[] = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'][$weekday]." {$hours[0]}-{$hours[1]}";
            }
        }

        return $lines;
    }

    /**
     * Each weekday from Monday to Sunday with its opening and closing time
     * ("11:00", "01:00"), or null when it is closed.
     *
     * @return array<int, array{0: string, 1: string}|null>
     */
    private static function week(Club $club): array
    {
        $rows = OpeningHour::where('club_id', $club->id)->get()->keyBy('weekday');
        $week = [];
        foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday) {
            $row = $rows->get($weekday);
            $week[$weekday] = ($row && ! $row->closed && $row->opens_at && $row->closes_at)
                ? [substr($row->opens_at, 0, 5), substr($row->closes_at, 0, 5)]
                : null;
        }

        return $week;
    }

    /**
     * "11:00" as "11 AM", "13:30" as "1:30 PM".
     */
    private static function clock(string $time): string
    {
        $at = CarbonImmutable::createFromFormat('H:i', $time);

        return $at->format($at->minute ? 'g:i A' : 'g A');
    }
}
