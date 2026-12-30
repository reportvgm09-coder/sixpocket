<?php

namespace App\Counter;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\PlaySession;
use App\Models\Station;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Starts a table: with the booking code (or a skip that is written down)
 * when it is booked, then as a members match with its players or a
 * non-members match.
 */
final class StartMatch
{
    public function __construct(
        private BookingCodeCheck $codes,
        private CheckInBooking $checkIn,
        private StartSession $walkIn,
        private MatchPlayers $players,
    ) {}

    /** @param  string  $from  "counter" or "website" */
    public function handle(Station $station, User $by, MatchStart $start, string $from = 'counter'): PlaySession
    {
        $members = $start->match === PlaySession::MEMBERS;
        if (! $members && $start->match !== PlaySession::NON_MEMBERS) {
            throw new CounterException('Choose the kind of match.');
        }
        $ps5 = $station->game === Game::Ps5;
        if ($members) {
            MatchPlayers::check($station->club_id, $start->players, $ps5);
        }
        $mode = ! $ps5 ? null : ($members ? (count($start->players) === 2 ? PlayerMode::Double : PlayerMode::Single) : $start->mode);

        return DB::transaction(function () use ($station, $by, $start, $from, $members, $mode) {
            $at = self::startsAt(Locks::freeStation($station), $start->at);
            $booking = $this->booking($station, $start);

            if ($booking) {
                if (! filled($start->code)) {
                    Activity::record('booking.code_skipped', $booking, $by, ['station' => $station->name, 'from' => $from]);
                }
                $session = $this->checkIn->handle($booking, $by, $at, $start->lateArrival || filled($start->code), $mode);
            } else {
                $until = $start->until ?? ($start->minutes ? $at->addMinutes($start->minutes) : null);
                $session = $this->walkIn->handle($station, $by, null, $until, $mode, $start->allowClash, at: $at);
            }

            if ($members) {
                $this->players->set($session, $start->players, $by);
            } else {
                $session->update(['match_kind' => PlaySession::NON_MEMBERS]);
            }

            return $session->fresh();
        });
    }

    private function booking(Station $station, MatchStart $start): ?Booking
    {
        if (filled($start->code)) {
            return $this->codes->find($station, $start->code, now());
        }
        if ($start->bookingId === null) {
            return null;
        }

        $booking = Booking::where('club_id', $station->club_id)->with('station')->findOrFail($start->bookingId);
        if ($booking->station_id !== $station->id) {
            throw new CounterException("That booking is for {$booking->station->name}.");
        }
        if (! $start->codeSkipped) {
            throw new CounterException('Enter the booking code, or skip it.');
        }

        return $booking;
    }

    /** When the button was pressed, but not before the last game there ended, nor later than now. */
    private static function startsAt(Station $station, ?CarbonInterface $at): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        if ($at === null || $at->greaterThan($now)) {
            return $now;
        }
        $lastEnd = PlaySession::where('station_id', $station->id)->max('ended_at');

        return $lastEnd && ($lastEnd = CarbonImmutable::parse($lastEnd))->greaterThan($at) ? $lastEnd : CarbonImmutable::instance($at);
    }
}
