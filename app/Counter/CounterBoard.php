<?php

namespace App\Counter;

use App\Billing\BillSummary;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Club;
use App\Models\PlaySession;
use App\Models\Station;
use Carbon\CarbonInterface;

/**
 * What the counter screen shows: every station's state, and the bills
 * still open.
 */
final class CounterBoard
{
    /**
     * @return array{
     *     stations: list<array{id: int, name: string, game: string, state: 'free'|'in_use'|'blocked'|'off', session?: array, block?: array}>,
     *     open_bills: list<array{id: int, label: string, total_paise: int, running: bool}>
     * }
     */
    public static function for(Club $club, CarbonInterface $now): array
    {
        $stations = $club->stations()->orderBy('sort')->orderBy('id')->get();
        $running = PlaySession::where('club_id', $club->id)->whereNull('ended_at')
            ->with('segments')->get()->keyBy('station_id');

        return [
            'stations' => $stations->map(fn (Station $station) => self::station($station, $running->get($station->id), $now))->all(),
            'open_bills' => self::openBills($club, $now),
        ];
    }

    private static function station(Station $station, ?PlaySession $session, CarbonInterface $now): array
    {
        $row = ['id' => $station->id, 'name' => $station->name, 'game' => $station->game->value];

        if ($session) {
            $time = array_sum(array_column(SessionCharges::lines($session, $now), 'amount_paise'));

            return $row + ['state' => 'in_use', 'session' => [
                'id' => $session->id,
                'customer' => $session->customer_name,
                'started_at' => $session->started_at->toIso8601String(),
                'expected_end_at' => $session->expected_end_at?->toIso8601String(),
                'mode' => $session->segments->last()?->mode?->value,
                'minutes' => (int) floor($session->started_at->diffInSeconds($now) / 60),
                'time_paise' => $time,
                'cafe_paise' => (int) BillLine::where('bill_id', $session->bill_id)->where('type', BillLine::CAFE)->sum('total_paise'),
                'bill_id' => $session->bill_id,
            ]];
        }

        if (! $station->active) {
            return $row + ['state' => 'off'];
        }

        if ($block = $station->activeBlock()) {
            return $row + ['state' => 'blocked', 'block' => [
                'reason' => $block->reason,
                'until' => $block->ends_at?->toIso8601String(),
            ]];
        }

        return $row + ['state' => 'free'];
    }

    /**
     * @return list<array{id: int, label: string, total_paise: int, running: bool}>
     */
    private static function openBills(Club $club, CarbonInterface $now): array
    {
        return Bill::where('club_id', $club->id)->where('status', Bill::OPEN)
            ->with(['sessions' => fn ($q) => $q->latest('id'), 'sessions.station'])
            ->orderBy('id')->get()
            ->map(function (Bill $bill) use ($now) {
                $summary = BillSummary::for($bill, $now);

                return [
                    'id' => $bill->id,
                    'label' => self::label($bill),
                    'total_paise' => $summary['total_paise'],
                    'running' => $summary['running'],
                ];
            })->all();
    }

    public static function label(Bill $bill): string
    {
        $station = $bill->sessions->first()?->station?->name;
        $parts = array_filter([$station ?? ($bill->customer_name ? null : 'Café bill'), $bill->customer_name]);

        return implode(' · ', $parts);
    }
}
