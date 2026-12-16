<?php

namespace App\Booking;

use App\Hub\TodayPause;
use App\Models\Booking;
use App\Models\Club;
use App\Models\PlaySession;
use App\Models\Station;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What the public map shows: each station's state and a short note, plus
 * whether the club is open. It never carries a name or a phone number.
 */
final class LiveFloor
{
    /**
     * @return array{
     *     open: array{open: bool, label: string},
     *     paused: bool,
     *     stations: list<array{id: int, state: 'in_use'|'soon'|'free'|'off'|'unknown', note: string, mode: ?string}>
     * }
     */
    public static function for(Club $club, CarbonInterface $now): array
    {
        $now = CarbonImmutable::instance($now);
        $rules = BookingRules::current();
        $open = OpeningHours::isOpen($club, $now);
        // The website can't see the floor while the club PC is out of touch.
        $paused = TodayPause::active($club, $now);

        $stations = $club->stations()->orderBy('sort')->orderBy('id')->get();
        $sessions = PlaySession::where('club_id', $club->id)->whereNull('ended_at')->with('segments')->get()->keyBy('station_id');
        $soon = Booking::where('club_id', $club->id)
            ->where('status', Booking::BOOKED)
            ->where('starts_at', '<=', $now->addMinutes($rules->soonMinutes))
            ->where('starts_at', '>', $now->subMinutes($rules->graceMinutes))
            ->orderBy('starts_at')
            ->get()
            ->unique('station_id')
            ->keyBy('station_id');

        return [
            'open' => ['open' => $open, 'label' => OpeningHours::statusLabel($club, $now)],
            'paused' => $paused,
            'stations' => $stations->map(fn (Station $station) => $paused && $station->active
                ? ['id' => $station->id, 'state' => 'unknown', 'note' => 'Call to check', 'mode' => null]
                : self::station($station, $sessions->get($station->id), $soon->get($station->id), $open, $now),
            )->values()->all(),
        ];
    }

    private static function station(Station $station, ?PlaySession $session, ?Booking $booking, bool $open, CarbonImmutable $now): array
    {
        $row = ['id' => $station->id, 'mode' => null];

        if ($session) {
            $until = $session->expected_end_at;

            return [
                'id' => $station->id,
                'state' => 'in_use',
                'note' => $until && $until->greaterThan($now) ? 'Free at '.$until->format('g:i A') : 'In use',
                'mode' => $session->segments->last()?->mode?->value,
            ];
        }
        if (! $station->active || $station->activeBlock()) {
            return $row + ['state' => 'off', 'note' => 'Not available'];
        }
        if ($booking) {
            return $row + ['state' => 'soon', 'note' => 'Booked at '.$booking->starts_at->format('g:i A')];
        }

        return $row + ['state' => 'free', 'note' => $open ? 'Free now' : 'Closed now'];
    }
}
