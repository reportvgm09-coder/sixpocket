<?php

namespace App\Counter;

use App\Billing\BillSummary;
use App\Booking\BookingRules;
use App\Booking\OpeningHours;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Customer;
use App\Models\PlaySession;
use App\Models\Station;
use App\Support\IndianMobile;
use App\Support\Mode;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the counter screen shows: every station's state, today's bookings,
 * and the bills still open.
 */
final class CounterBoard
{
    /** Booking statuses as counter staff read them. */
    public const STATUS = [
        Booking::BOOKED => 'Booked',
        Booking::CHECKED_IN => 'Arrived',
        Booking::COMPLETED => 'Played',
        Booking::CANCELLED => 'Cancelled',
        Booking::NO_SHOW => 'No-show',
    ];

    /**
     * @return array{
     *     stations: list<array{id: int, name: string, game: string, state: 'free'|'booked'|'in_use'|'blocked'|'off', next: ?array, booking?: array, session?: array, overrun?: bool, block?: array}>,
     *     open_bills: list<array{id: int, label: string, total_paise: int, running: bool}>,
     *     bookings: list<array<string, mixed>>,
     *     latest_online_id: ?string,
     *     latest_online_text: ?string
     * }
     */
    public static function for(Club $club, CarbonInterface $now): array
    {
        $stations = $club->stations()->orderBy('sort')->orderBy('id')->get();
        $running = PlaySession::where('club_id', $club->id)->whereNull('ended_at')
            ->with('segments', 'players.customer', 'bill.customer.memberships')->get()->keyBy('station_id');
        $bookings = self::todaysBookings($club, $now);

        // A booking waits for its customer until its start plus the grace
        // period; the earliest one waiting on each station comes next.
        $grace = BookingRules::for($club)->graceMinutes;
        $next = $bookings
            ->filter(fn (Booking $b) => $b->status === Booking::BOOKED && $b->starts_at->addMinutes($grace)->greaterThan($now))
            ->groupBy('station_id')->map->first();

        $latest = Booking::where('club_id', $club->id)->where('source', Booking::ONLINE)->latest('id')->with('station', 'customer')->first();

        return [
            'stations' => $stations->map(fn (Station $station) => self::station($station, $running->get($station->id), $next->get($station->id), $now, $bookings))->all(),
            'open_bills' => self::openBills($club, $now),
            'bookings' => $bookings->map(fn (Booking $b) => self::bookingRow($b, $bookings))->values()->all(),
            'latest_online_id' => $latest?->id,
            'latest_online_text' => $latest ? $latest->customerName().' booked '.$latest->station->name.' for '.$latest->starts_at->format('D g:i A').'.' : null,
        ];
    }

    /**
     * What the 3D floor map needs to draw each table: its place in the room,
     * its state, and the text beside its name.
     *
     * @param  list<array<string, mixed>>  $stations  from for()
     * @return list<array{id: int, name: string, game: string, x: int, y: int, w: int, h: int, state: string, started: ?int, text: ?string}>
     */
    public static function floor(array $stations): array
    {
        return array_map(fn (array $s) => ['id' => $s['id'], 'name' => $s['name'], 'game' => $s['game']] + $s['map'] + [
            'state' => $s['state'],
            'started' => isset($s['session']) ? Carbon::parse($s['session']['started_at'])->getTimestampMs() : null,
            'text' => match ($s['state']) {
                'in_use' => Money::format($s['session']['time_paise']),
                'booked' => Carbon::parse($s['next']['starts_at'])->format('g:i A'),
                default => null,
            },
        ], $stations);
    }

    /**
     * A booking as the counter shows it. The phone number is shown in full:
     * staff call customers who are running late.
     *
     * @return array<string, mixed>
     */
    public static function bookingRow(Booking $booking, ?Collection $sameDay = null): array
    {
        $booking->loadMissing('station', 'customer.memberships');
        $phone = $booking->customer?->phone;

        return [
            'id' => $booking->id,
            'code' => $booking->code,
            'customer' => $booking->customerName(),
            'member' => $booking->customer?->memberLabel($booking->club_id),
            'phone' => $phone ? IndianMobile::display($phone) : null,
            'station_id' => $booking->station_id,
            'station' => $booking->station->name,
            'starts_at' => $booking->starts_at->toIso8601String(),
            'ends_at' => $booking->ends_at->toIso8601String(),
            'mode' => $booking->mode?->value,
            'source' => $booking->source,
            'status' => $booking->status,
            'no_shows' => self::noShows($booking->customer),
            'clash' => self::clash($booking, $sameDay),
            'station_off' => ! $booking->station->active,
        ];
    }

    /**
     * Whose other live booking is on the same table at an overlapping
     * time. Locks stop this on one database; it happens when the website takes
     * a booking in the seconds before it hears about the club PC's own.
     *
     * @param  Collection<int, Booking>|null  $sameDay  the day's bookings, when already loaded
     */
    private static function clash(Booking $booking, ?Collection $sameDay): ?string
    {
        $live = [Booking::BOOKED, Booking::CHECKED_IN];
        if (! in_array($booking->status, $live, true)) {
            return null;
        }

        if ($sameDay !== null) {
            $other = $sameDay->first(fn (Booking $other) => $other->id !== $booking->id
                && $other->station_id === $booking->station_id
                && in_array($other->status, $live, true)
                && $other->starts_at->lessThan($booking->ends_at)
                && $other->ends_at->greaterThan($booking->starts_at));
        } else {
            $other = Booking::where('station_id', $booking->station_id)->whereKeyNot($booking->id)
                ->whereIn('status', $live)
                ->where('starts_at', '<', $booking->ends_at)->where('ends_at', '>', $booking->starts_at)
                ->with('customer')->orderBy('starts_at')->first();
        }

        return $other ? ($other->customerName() ?? 'another booking').' at '.$other->starts_at->format('g:i A') : null;
    }

    /**
     * How many bookings this number has missed. Only the website holds every
     * booking, so the club PC shows the count the website sent.
     */
    public static function noShows(?Customer $customer): int
    {
        if ($customer === null) {
            return 0;
        }
        if (Mode::isHub()) {
            return (int) $customer->no_shows;
        }

        return (int) ($customer->no_show_count ?? $customer->bookings()->where('status', Booking::NO_SHOW)->count());
    }

    /**
     * Bookings that start in today's business day (opening to closing,
     * past midnight), in start order, whatever their status.
     *
     * @return Collection<int, Booking>
     */
    private static function todaysBookings(Club $club, CarbonInterface $now): Collection
    {
        $day = OpeningHours::businessDate($club, $now);
        $hours = OpeningHours::forDate($club, $day);
        [$from, $to] = $hours ? [$hours['opens'], $hours['closes']] : [$day, $day->addDay()];

        return Booking::where('club_id', $club->id)
            ->where('starts_at', '>=', $from)->where('starts_at', '<', $to)
            ->with(['station', 'customer.memberships', 'customer' => fn ($q) => $q->withCount(['bookings as no_show_count' => fn ($q) => $q->where('status', Booking::NO_SHOW)])])
            ->orderBy('starts_at')->orderBy('id')
            ->get();
    }

    private static function station(Station $station, ?PlaySession $session, ?Booking $next, CarbonInterface $now, Collection $bookings): array
    {
        $row = ['id' => $station->id, 'name' => $station->name, 'game' => $station->game->value,
            'map' => ['x' => $station->map_x, 'y' => $station->map_y, 'w' => $station->map_w, 'h' => $station->map_h], 'next' => $next ? self::bookingRow($next, $bookings) : null];
        $due = $next && $next->starts_at->subMinutes((int) config('sixpocket.booking.counter_due_minutes'))->lessThanOrEqualTo($now);

        if ($session) {
            $time = array_sum(array_column(SessionCharges::lines($session, $now), 'amount_paise'));

            return $row + ['state' => 'in_use', 'session' => [
                'id' => $session->id,
                'players' => $session->match_kind === PlaySession::MEMBERS ? $session->playersLabel() : null,
                'customer' => $session->customer_name ?? $session->bill?->customer?->displayName(),
                'member' => $session->bill?->customer?->memberLabel($station->club_id),
                'started_at' => $session->started_at->toIso8601String(),
                'expected_end_at' => $session->expected_end_at?->toIso8601String(),
                'mode' => $session->segments->last()?->mode?->value,
                'minutes' => (int) floor($session->started_at->diffInSeconds($now) / 60),
                'time_paise' => $time,
                'cafe_paise' => (int) BillLine::where('bill_id', $session->bill_id)->where('type', BillLine::CAFE)->sum('total_paise'),
                'bill_id' => $session->bill_id,
            ], 'overrun' => $due];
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

        if ($due) {
            return $row + ['state' => 'booked', 'booking' => $row['next']];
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
                    'share' => $bill->split_from_id !== null,
                ];
            })->all();
    }

    public static function label(Bill $bill): string
    {
        if ($bill->split_from_id !== null) {
            $station = $bill->splitFrom?->sessions()->with('station')->latest('id')->first()?->station?->name;

            return implode(' · ', array_filter([$station, $bill->customer_name ?? 'Guest']));
        }

        $station = $bill->sessions->first()?->station?->name;
        $parts = array_filter([$station ?? ($bill->customer_name ? null : 'Café bill'), $bill->customer_name]);

        return implode(' · ', $parts);
    }
}
