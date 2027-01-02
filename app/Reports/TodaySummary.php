<?php

namespace App\Reports;

use App\Booking\OpeningHours;
use App\Counter\CounterBoard;
use App\Models\Club;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The owner's home page (admin design, 6): today's takings so far, each
 * table with its collection and hours, café orders by category and the club PC.
 */
final class TodaySummary
{
    /** The PC counts as online when it was in touch within this. */
    public const ONLINE_SECONDS = 60;

    /**
     * @return array{day: string, takings: array<string, mixed>, tables: list<array{id: int, name: string, game: string, state: string, text: string, start: ?int, bill: ?string, since: ?int, running_paise: int, paise: int, minutes: int}>, cafe: array<string, mixed>, pc: ?array{online: bool, last_sent: ?string}}
     */
    public static function for(Club $club, CarbonInterface $now): array
    {
        $now = CarbonImmutable::instance($now);
        $day = OpeningHours::businessDate($club, $now);
        $range = DayRange::of($club, $day, $day);
        $sold = collect(Insights::rows($club, $range));
        $stamp = fn (CarbonInterface $at, string $format) => $at->format($format).($at->isSameDay($now) ? '' : ' on '.$at->format('j M'));
        $hub = $club->hub()->first();

        return [
            'day' => $day->toDateString(),
            'takings' => TakingsReport::for($club, $range)['totals'],
            'tables' => self::tables($club, $range, $now, $sold),
            'cafe' => self::cafe($sold->where(2, 'Café')),
            'pc' => $hub ? [
                'online' => (bool) $hub->last_seen_at?->greaterThan($now->subSeconds(self::ONLINE_SECONDS)),
                'last_sent' => $hub->caught_up_at ? $stamp($hub->caught_up_at->setTimezone(config('app.timezone')), 'g:i:s A') : null,
            ] : null,
        ];
    }

    /**
     * Each table and PS5: how it is now, what its paid time brought in
     * today, and how long it was played, the running game included.
     */
    private static function tables(Club $club, DayRange $range, CarbonImmutable $now, Collection $sold): array
    {
        $paise = $sold->where(2, '!=', 'Café')->groupBy(3)->map(fn ($rows) => $rows->sum(7));
        $seconds = [];
        $played = DB::table('session_segments as s')->join('play_sessions as p', 'p.id', '=', 's.play_session_id')
            ->where('p.club_id', $club->id)->where('s.started_at', '>=', $range->start)->where('s.started_at', '<', $range->end)
            ->get(['s.station_id', 's.started_at', 's.ended_at']);
        foreach ($played as $part) {
            $from = CarbonImmutable::parse($part->started_at, config('app.timezone'));
            $to = $part->ended_at ? CarbonImmutable::parse($part->ended_at, config('app.timezone')) : $now;
            $seconds[$part->station_id] = ($seconds[$part->station_id] ?? 0) + max(0, $to->getTimestamp() - $from->getTimestamp());
        }

        return array_map(fn (array $s) => [
            'id' => $s['id'], 'name' => $s['name'], 'game' => $s['game'], 'state' => $s['state'], 'text' => self::floorText($s),
            'start' => in_array($s['state'], ['free', 'booked'], true) ? $s['id'] : null,
            'bill' => $s['session']['bill_id'] ?? null,
            'since' => isset($s['session']) ? CarbonImmutable::parse($s['session']['started_at'])->getTimestamp() : null,
            'running_paise' => isset($s['session']) ? $s['session']['time_paise'] + $s['session']['cafe_paise'] : 0,
            'paise' => (int) ($paise[$s['name']] ?? 0),
            'minutes' => intdiv($seconds[$s['id']] ?? 0, 60),
        ], CounterBoard::for($club, $now)['stations']);
    }

    /**
     * The café orders paid today: a row per menu category and its items, a
     * column per way of paying, the biggest first.
     */
    private static function cafe(Collection $sold): array
    {
        $used = $sold->pluck(4)->unique();
        $methods = collect(['Cash', 'UPI', 'Card'])->merge($used)->unique()->values()->all();
        $sums = fn (Collection $rows) => [
            'qty' => (int) round($rows->sum(10)),
            'paise' => (int) $rows->sum(7),
            'methods' => collect($methods)->mapWithKeys(fn (string $m) => [$m => (int) $rows->where(4, $m)->sum(7)])->all(),
        ];

        return [
            'methods' => $methods,
            'categories' => $sold->groupBy(9)->map(fn (Collection $rows, $name) => ['name' => (string) $name] + $sums($rows) + [
                'items' => $rows->groupBy(3)->map(fn (Collection $own, $item) => ['name' => (string) $item] + $sums($own))->sortByDesc('paise')->values()->all(),
            ])->sortByDesc('paise')->values()->all(),
            'total' => $sums($sold),
        ];
    }

    /**
     * "playing", "booked 8:30 PM", "blocked: cleaning", "free".
     *
     * @param  array<string, mixed>  $station  a CounterBoard station row
     */
    private static function floorText(array $station): string
    {
        $time = fn (string $iso) => CarbonImmutable::parse($iso)->setTimezone(config('app.timezone'))->format('g:i A');

        return match ($station['state']) {
            'in_use' => 'playing',
            'booked' => 'booked '.$time($station['booking']['starts_at']),
            'blocked' => 'blocked'.($station['block']['reason'] ? ': '.$station['block']['reason'] : ''),
            'off' => 'switched off',
            default => 'free'.($station['next'] ? ' · next '.$time($station['next']['starts_at']) : ''),
        };
    }
}
