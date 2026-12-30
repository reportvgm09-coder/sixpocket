<?php

namespace App\Reports;

use App\Booking\BookingRules;
use App\Booking\OpeningHours;
use App\Counter\CounterBoard;
use App\Credit\Balance;
use App\Models\Booking;
use App\Models\CashCount;
use App\Models\Club;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The owner's home page (admin design, 6): today's takings so far, the
 * floor now, the rest of today's bookings, expenses, the last cash count,
 * open bills and the club PC.
 */
final class TodaySummary
{
    /** The PC counts as online when it was in touch within this. */
    public const ONLINE_SECONDS = 60;

    /**
     * @return array{day: string, takings: array<string, mixed>, floor: list<array{name: string, state: string, text: string}>, next_bookings: list<array{time: string, station: string, customer: ?string}>, expenses_paise: int, last_count: ?array{at: string, difference: string}, open_bills: array{count: int, total_paise: int}, owed_paise: int, owed_count: int, pc: ?array{online: bool, last_sent: ?string}}
     */
    public static function for(Club $club, CarbonInterface $now): array
    {
        $now = CarbonImmutable::instance($now);
        $day = OpeningHours::businessDate($club, $now);
        $board = CounterBoard::for($club, $now);
        $grace = BookingRules::for($club)->graceMinutes;
        $stamp = fn (CarbonInterface $at, string $format) => $at->format($format).($at->isSameDay($now) ? '' : ' on '.$at->format('j M'));

        $last = CashCount::where('club_id', $club->id)->where('counted_at', '<=', $now)
            ->orderByDesc('counted_at')->orderByDesc('id')->first();
        $hub = $club->hub()->first();
        $owed = Balance::owing($club)->filter(fn (int $paise) => $paise > 0);

        return [
            'day' => $day->toDateString(),
            'takings' => TakingsReport::for($club, DayRange::of($club, $day, $day))['totals'],
            'floor' => array_map(fn (array $s) => [
                'start' => in_array($s['state'], ['free', 'booked'], true) ? $s['id'] : null, 'bill' => $s['session']['bill_id'] ?? null, 'name' => $s['name'], 'state' => $s['state'], 'text' => self::floorText($s)], $board['stations']),
            'next_bookings' => array_values(array_map(
                fn (array $b) => ['time' => CarbonImmutable::parse($b['starts_at'])->setTimezone(config('app.timezone'))->format('g:i A'), 'station' => $b['station'], 'customer' => $b['customer']],
                array_filter($board['bookings'], fn (array $b) => $b['status'] === Booking::BOOKED
                    && CarbonImmutable::parse($b['starts_at'])->addMinutes($grace)->greaterThan($now)),
            )),
            'expenses_paise' => (int) DB::table('expenses')->where('club_id', $club->id)
                ->where('spent_on', '>=', $day->toDateString())->where('spent_on', '<', $day->addDay()->toDateString())
                ->sum('amount_paise'),
            'last_count' => $last ? ['at' => $stamp($last->counted_at, 'g:i A'), 'difference' => $last->differenceText()] : null,
            'open_bills' => [
                'count' => count($board['open_bills']),
                'total_paise' => array_sum(array_column($board['open_bills'], 'total_paise')),
            ],
            'owed_paise' => (int) $owed->sum(),
            'owed_count' => $owed->count(),
            'pc' => $hub ? [
                'online' => (bool) $hub->last_seen_at?->greaterThan($now->subSeconds(self::ONLINE_SECONDS)),
                'last_sent' => $hub->caught_up_at ? $stamp($hub->caught_up_at->setTimezone(config('app.timezone')), 'g:i:s A') : null,
            ] : null,
        ];
    }

    /**
     * "playing 0:42 (₹252)", "booked 8:30 PM", "blocked: cleaning", "free".
     *
     * @param  array<string, mixed>  $station  a CounterBoard station row
     */
    private static function floorText(array $station): string
    {
        $time = fn (string $iso) => CarbonImmutable::parse($iso)->setTimezone(config('app.timezone'))->format('g:i A');

        return match ($station['state']) {
            'in_use' => sprintf('playing %d:%02d (%s)', intdiv($station['session']['minutes'], 60), $station['session']['minutes'] % 60,
                Money::format($station['session']['time_paise'] + $station['session']['cafe_paise'])),
            'booked' => 'booked '.$time($station['booking']['starts_at']),
            'blocked' => 'blocked'.($station['block']['reason'] ? ': '.$station['block']['reason'] : ''),
            'off' => 'switched off',
            default => 'free'.($station['next'] ? ' · next '.$time($station['next']['starts_at']) : ''),
        };
    }
}
