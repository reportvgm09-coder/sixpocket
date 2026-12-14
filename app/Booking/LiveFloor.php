<?php

namespace App\Booking;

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
     *     stations: list<array{id: int, state: 'in_use'|'soon'|'free'|'off', note: string, mode: ?string}>
     * }
     */
    public static function for(Club $club, CarbonInterface $now): array
    {
        $now = CarbonImmutable::instance($now);
        $rules = BookingRules::current();
        $open = OpeningHours::isOpen($club, $now);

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
            'stations' => $stations->map(fn (Station $station) => self::station(
                $station, $sessions->get($station->id), $soon->get($station->id), $open, $now,
            ))->values()->all(),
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
