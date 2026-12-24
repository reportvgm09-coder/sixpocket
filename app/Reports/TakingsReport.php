<?php

namespace App\Reports;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Booking;
use App\Models\Club;
use App\Models\CreditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Takings by business day (admin design, 7.1). Adds up stored figures:
 * bills' totals, their lines and payments. Takings are paid bills only;
 * cancelled ones are counted separately. Table time and café are the
 * lines' prices before the bill's discount, shown next to the discounts.
 */
final class TakingsReport
{
    public const GAMES = ['snooker' => 'Snooker', 'pool' => 'Pool', 'ps5_single' => 'PS5 1 player', 'ps5_double' => 'PS5 2 players'];

    public const SESSIONS = ['walk_in' => 'Walk-ins', 'online' => 'Online bookings', 'phone' => 'Phone bookings'];

    /**
     * @return array{from: string, to: string, days: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public static function for(Club $club, DayRange $range): array
    {
        $days = [];
        foreach ($range->days() as $day) {
            $days[$day] = ['day' => $day] + self::blank();
        }
        $at = fn (string $time) => CarbonImmutable::parse($time, config('app.timezone'));
        $dayOfBill = [];

        foreach (self::bills($club, $range)->get(['id', 'status', 'paid_at', 'total_paise', 'discount_paise', 'discount_reason']) as $bill) {
            $day = $range->dayOf($at($bill->paid_at));
            if (! isset($days[$day])) {
                continue;
            }
            $row = &$days[$day];
            if ($bill->status === Bill::CANCELLED) {
                $row['cancelled_count']++;
                $row['cancelled_paise'] += $bill->total_paise;

                continue;
            }

            $dayOfBill[$bill->id] = $day;
            $row['bills_count']++;
            $row['takings_paise'] += $bill->total_paise;
            if ($bill->discount_paise > 0) {
                $row['discount_paise'] += $bill->discount_paise;
                $row['discount_count']++;
                $reason = trim((string) $bill->discount_reason);
                if ($reason !== '' && ! in_array($reason, $row['discount_reasons'], true)) {
                    $row['discount_reasons'][] = $reason;
                }
            }
            unset($row);
        }

        $lines = DB::table('bill_lines as l')
            ->joinSub(self::bills($club, $range)->where('status', Bill::PAID)->select('id'), 'b', 'b.id', '=', 'l.bill_id')
            ->leftJoin('session_segments as s', 's.id', '=', 'l.session_segment_id')
            ->leftJoin('stations as st', 'st.id', '=', 's.station_id')
            ->groupBy('l.bill_id', 'l.type', 'st.game', 's.mode')
            ->selectRaw('l.bill_id, l.type, st.game, s.mode, sum(l.total_paise) as total, sum(coalesce(l.cgst_paise, 0) + coalesce(l.sgst_paise, 0)) as gst')
            ->get();
        foreach ($lines as $line) {
            $day = $dayOfBill[$line->bill_id] ?? null;
            if ($day === null) {
                continue;
            }
            $days[$day]['gst_paise'] += (int) $line->gst;
            if ($line->type === BillLine::CAFE) {
                $days[$day]['cafe_paise'] += (int) $line->total;
            } else {
                $days[$day]['tables_paise'][self::gameKey($line->game, $line->mode)] += (int) $line->total;
            }
        }

        $payments = DB::table('payments as p')
            ->joinSub(self::bills($club, $range)->where('status', Bill::PAID)->select('id'), 'b', 'b.id', '=', 'p.bill_id')
            ->groupBy('p.bill_id', 'p.method')
            ->selectRaw('p.bill_id, p.method, sum(p.amount_paise) as paid')
            ->get();
        foreach ($payments as $payment) {
            $day = $dayOfBill[$payment->bill_id] ?? null;
            if ($day !== null && isset($days[$day]['methods'][$payment->method])) {
                $days[$day]['methods'][$payment->method] += (int) $payment->paid;
            }
        }

        // Money paid back against accounts isn't takings: the bill already was.
        $entries = DB::table('credit_entries')->where('club_id', $club->id)
            ->whereIn('type', [CreditEntry::REPAYMENT, CreditEntry::WRITE_OFF])
            ->where('created_at', '>=', $range->start)->where('created_at', '<', $range->end)
            ->get(['type', 'method', 'amount_paise', 'created_at']);
        foreach ($entries as $entry) {
            $day = $range->dayOf($at($entry->created_at));
            if (! isset($days[$day])) {
                continue;
            }
            if ($entry->type === CreditEntry::WRITE_OFF) {
                $days[$day]['written_off_paise'] -= (int) $entry->amount_paise;
            } elseif (isset($days[$day]['collected'][$entry->method])) {
                $days[$day]['collected'][$entry->method] -= (int) $entry->amount_paise;
            }
        }

        $sessions = DB::table('play_sessions as ps')
            ->leftJoin('bookings as bk', 'bk.play_session_id', '=', 'ps.id')
            ->where('ps.club_id', $club->id)
            ->where('ps.started_at', '>=', $range->start)->where('ps.started_at', '<', $range->end)
            ->get(['ps.started_at', 'bk.source']);
        foreach ($sessions as $session) {
            $day = $range->dayOf($at($session->started_at));
            $how = match ($session->source) {
                Booking::ONLINE => 'online',
                Booking::PHONE => 'phone',
                default => 'walk_in',
            };
            if (isset($days[$day])) {
                $days[$day]['sessions'][$how]++;
            }
        }

        $noShows = DB::table('bookings')->where('club_id', $club->id)->where('status', Booking::NO_SHOW)
            ->where('starts_at', '>=', $range->start)->where('starts_at', '<', $range->end)
            ->pluck('starts_at');
        foreach ($noShows as $startsAt) {
            $day = $range->dayOf($at($startsAt));
            if (isset($days[$day])) {
                $days[$day]['no_shows']++;
            }
        }

        $expenses = DB::table('expenses')->where('club_id', $club->id)
            ->where('spent_on', '>=', $range->from->toDateString())->where('spent_on', '<', $range->to->addDay()->toDateString())
            ->groupBy('spent_on')->selectRaw('spent_on, sum(amount_paise) as spent')->get();
        foreach ($expenses as $expense) {
            $day = substr((string) $expense->spent_on, 0, 10);
            if (isset($days[$day])) {
                $days[$day]['expenses_paise'] += (int) $expense->spent;
            }
        }

        $totals = self::blank();
        foreach ($days as &$row) {
            $row['net_paise'] = $row['takings_paise'] - $row['expenses_paise'];
            $row['net_after_gst_paise'] = $row['takings_paise'] - $row['gst_paise'] - $row['expenses_paise'];
            $totals = self::add($totals, $row);
        }
        unset($row);

        return [
            'from' => $range->from->toDateString(),
            'to' => $range->to->toDateString(),
            'days' => array_values($days),
            'totals' => $totals,
        ];
    }

    /**
     * One row per day, then the totals, amounts in rupees.
     */
    public static function csv(array $report): string
    {
        $columns = [
            'Takings' => fn ($r) => Csv::rupees($r['takings_paise']),
            'Bills' => fn ($r) => $r['bills_count'],
            'Snooker' => fn ($r) => Csv::rupees($r['tables_paise']['snooker']),
            'Pool' => fn ($r) => Csv::rupees($r['tables_paise']['pool']),
            'PS5 1 player' => fn ($r) => Csv::rupees($r['tables_paise']['ps5_single']),
            'PS5 2 players' => fn ($r) => Csv::rupees($r['tables_paise']['ps5_double']),
            'Café' => fn ($r) => Csv::rupees($r['cafe_paise']),
            'Discounts' => fn ($r) => Csv::rupees($r['discount_paise']),
            'Discounted bills' => fn ($r) => $r['discount_count'],
            'GST inside' => fn ($r) => Csv::rupees($r['gst_paise']),
            'Cash' => fn ($r) => Csv::rupees($r['methods']['cash']),
            'UPI' => fn ($r) => Csv::rupees($r['methods']['upi']),
            'Card' => fn ($r) => Csv::rupees($r['methods']['card']),
            'On credit' => fn ($r) => Csv::rupees($r['methods']['credit']),
            'Credit collected (cash)' => fn ($r) => Csv::rupees($r['collected']['cash']),
            'Credit collected (UPI)' => fn ($r) => Csv::rupees($r['collected']['upi']),
            'Credit collected (card)' => fn ($r) => Csv::rupees($r['collected']['card']),
            'Written off' => fn ($r) => Csv::rupees($r['written_off_paise']),
            'Walk-ins' => fn ($r) => $r['sessions']['walk_in'],
            'Online bookings' => fn ($r) => $r['sessions']['online'],
            'Phone bookings' => fn ($r) => $r['sessions']['phone'],
            'No-shows' => fn ($r) => $r['no_shows'],
            'Cancelled bills' => fn ($r) => $r['cancelled_count'],
            'Cancelled amount' => fn ($r) => Csv::rupees($r['cancelled_paise']),
            'Expenses' => fn ($r) => Csv::rupees($r['expenses_paise']),
            'Takings minus expenses' => fn ($r) => Csv::rupees($r['net_paise']),
            'Takings minus GST and expenses' => fn ($r) => Csv::rupees($r['net_after_gst_paise']),
        ];
        $row = fn (string $label, array $r) => [$label, ...array_map(fn ($cell) => $cell($r), array_values($columns))];

        return Csv::write([
            ['Day', ...array_keys($columns)],
            ...array_map(fn ($day) => $row($day['day'], $day), $report['days']),
            $row('Total', $report['totals']),
        ]);
    }

    /**
     * Paid and cancelled bills of the club paid inside the range.
     */
    private static function bills(Club $club, DayRange $range): Builder
    {
        return DB::table('bills')->where('club_id', $club->id)
            ->whereIn('status', [Bill::PAID, Bill::CANCELLED])
            ->where('paid_at', '>=', $range->start)->where('paid_at', '<', $range->end);
    }

    private static function gameKey(?string $game, ?string $mode): string
    {
        return match ($game) {
            Game::Snooker->value => 'snooker',
            Game::Pool->value => 'pool',
            default => $mode === PlayerMode::Double->value ? 'ps5_double' : 'ps5_single',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function blank(): array
    {
        return [
            'takings_paise' => 0,
            'bills_count' => 0,
            'tables_paise' => array_fill_keys(array_keys(self::GAMES), 0),
            'cafe_paise' => 0,
            'discount_paise' => 0,
            'discount_count' => 0,
            'discount_reasons' => [],
            'gst_paise' => 0,
            'methods' => ['cash' => 0, 'upi' => 0, 'card' => 0, 'credit' => 0],
            'collected' => ['cash' => 0, 'upi' => 0, 'card' => 0],
            'written_off_paise' => 0,
            'sessions' => array_fill_keys(array_keys(self::SESSIONS), 0),
            'no_shows' => 0,
            'cancelled_count' => 0,
            'cancelled_paise' => 0,
            'expenses_paise' => 0,
            'net_paise' => 0,
            'net_after_gst_paise' => 0,
        ];
    }

    /**
     * Sums a day into the totals; discount reasons are joined, once each.
     */
    private static function add(array $into, array $day): array
    {
        foreach ($into as $key => $value) {
            if ($key === 'discount_reasons') {
                $into[$key] = array_values(array_unique([...$value, ...$day[$key]]));
            } elseif (is_array($value)) {
                $into[$key] = self::add($value, $day[$key]);
            } else {
                $into[$key] = $value + $day[$key];
            }
        }

        return $into;
    }
}
