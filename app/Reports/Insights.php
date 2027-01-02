<?php

namespace App\Reports;

use App\Booking\OpeningHours;
use App\Enums\Game;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Club;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The paid bills' lines behind the home page's chart and pivot table. The
 * browser groups them, so switching the view needs no new request. Each
 * line is after its discount and the bill's rounding, so any grouping adds
 * up to the takings on the Takings page.
 */
final class Insights
{
    /** The ranges on offer, in business days up to today. */
    public const DAYS = [7, 30, 90];

    /**
     * @return array{days: list<string>, rows: list<list<int|float|string>>} the rows as rows() gives them
     */
    public static function for(Club $club, CarbonInterface $now, int $days): array
    {
        $days = in_array($days, self::DAYS, true) ? $days : 30;
        $today = OpeningHours::businessDate($club, $now);
        $range = DayRange::of($club, $today->subDays($days - 1), $today);

        return ['days' => $range->days(), 'rows' => self::rows($club, $range)];
    }

    /**
     * Each row: day number, hour paid, kind, table or item, paid by, staff,
     * bill number, paise, minutes played, menu category (or the game), quantity.
     *
     * @return list<array{0: int, 1: int, 2: string, 3: string, 4: string, 5: string, 6: int, 7: int, 8: int, 9: string, 10: int|float}>
     */
    public static function rows(Club $club, DayRange $range): array
    {
        $dayNumber = array_flip($range->days());

        $bills = DB::table('bills as b')->leftJoin('users as u', 'u.id', '=', 'b.closed_by')
            ->where('b.club_id', $club->id)->where('b.status', Bill::PAID)
            ->where('b.paid_at', '>=', $range->start)->where('b.paid_at', '<', $range->end)
            ->orderBy('b.paid_at')->get(['b.id', 'b.split_from_id', 'b.paid_at', 'b.total_paise', 'u.name as staff'])->keyBy('id');
        $paid = fn (string $column) => DB::table('bills')->where('club_id', $club->id)->where('status', Bill::PAID)
            ->where('paid_at', '>=', $range->start)->where('paid_at', '<', $range->end)->whereNotNull($column)->select($column);

        $methods = DB::table('payments')->whereIn('bill_id', $paid('id'))
            ->get(['bill_id', 'method'])->groupBy('bill_id')
            ->map(fn ($rows) => $rows->pluck('method')->unique()->count() > 1 ? 'Two ways' : (Payment::METHODS[$rows[0]->method] ?? $rows[0]->method));

        $lines = DB::table('bill_lines as l')->whereIn('l.bill_id', $paid('id'))
            ->leftJoin('session_segments as s', 's.id', '=', 'l.session_segment_id')
            ->leftJoin('stations as st', 'st.id', '=', 's.station_id')
            ->leftJoin('menu_items as m', 'm.id', '=', 'l.menu_item_id')
            ->leftJoin('menu_categories as mc', 'mc.id', '=', 'm.menu_category_id')
            ->orderBy('l.id')
            ->get(['l.bill_id', 'l.type', 'l.description', 'l.total_paise', 'l.discount_share_paise', 'l.minutes', 'l.qty',
                'l.session_segment_id', 'l.menu_item_id', 'st.name as station', 'st.game', 'm.name as item', 'mc.name as category'])
            ->groupBy('bill_id');

        // A share of a split bill gets its part of the whole bill's minutes and quantities.
        $what = fn ($line) => $line->session_segment_id ?? 'item-'.$line->menu_item_id;
        $whole = DB::table('bill_lines')->whereIn('bill_id', $paid('split_from_id'))
            ->get(['bill_id', 'session_segment_id', 'menu_item_id', 'total_paise', 'minutes', 'qty'])
            ->groupBy(fn ($line) => $line->bill_id.'|'.$what($line))
            ->map(fn ($same) => ['paise' => $same->sum('total_paise'), 'minutes' => $same->sum('minutes'), 'qty' => $same->sum('qty')]);

        $rows = [];
        $number = 0;
        foreach ($bills as $id => $bill) {
            $at = CarbonImmutable::parse($bill->paid_at, config('app.timezone'));
            $day = $dayNumber[$range->dayOf($at)] ?? null;
            $own = $lines[$id] ?? null;
            if ($day === null || ! $own) {
                continue;
            }

            $paise = $own->map(fn ($l) => (int) $l->total_paise - (int) $l->discount_share_paise)->all();
            $biggest = array_search(max($paise), $paise, true);
            $paise[$biggest] += (int) $bill->total_paise - array_sum($paise);

            foreach ($own as $i => $line) {
                $time = $line->type === BillLine::TIME;
                $from = $bill->split_from_id ? ($whole[$bill->split_from_id.'|'.$what($line)] ?? null) : null;
                $part = $from && $from['paise'] ? $line->total_paise / $from['paise'] : null;
                $kind = $time ? self::kind($line->game) : 'Café';
                $rows[] = [
                    $day, $at->hour, $kind,
                    (string) ($time ? ($line->station ?? $line->description) : ($line->item ?? $line->description)),
                    $methods[$id] ?? 'Nothing to pay', (string) ($bill->staff ?? 'Unknown'), $number, $paise[$i],
                    $time ? (int) round($part === null ? (int) $line->minutes : $from['minutes'] * $part) : 0,
                    $time ? $kind : (string) ($line->category ?? 'Other'),
                    $part === null ? (int) $line->qty : round($from['qty'] * $part, 3),
                ];
            }
            $number++;
        }

        return $rows;
    }

    private static function kind(?string $game): string
    {
        return match ($game) {
            Game::Snooker->value => 'Snooker',
            Game::Pool->value => 'Pool',
            default => 'PS5',
        };
    }
}
