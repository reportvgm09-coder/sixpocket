<?php

namespace App\Booking;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Hub\TodayPause;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Customer;
use App\Models\Station;
use App\Support\IndianMobile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Books a station for a customer, online or for a phone caller.
 *
 * The stations of the game and the customer row are locked before the
 * slot and the per-number limit are checked again, so two people pressing
 * Book at the same moment are served one after the other and the second
 * is told the time has gone.
 */
final class CreateBooking
{
    public function handle(Club $club, BookingRequest $r, CarbonInterface $now): Booking
    {
        $now = CarbonImmutable::instance($now);
        $rules = BookingRules::current();

        if ($repeat = $this->repeat($club, $r)) {
            return $repeat;
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $r->name));
        // Online the number is enough; staff ask callers for a name.
        $named = $name !== '' || $r->source !== Booking::ONLINE;
        if ($named && (mb_strlen($name) < 2 || mb_strlen($name) > 40)) {
            throw BookingException::invalid('name', 'Enter your name (2 to 40 letters).');
        }
        $phone = IndianMobile::normalize($r->phone)
            ?? throw BookingException::invalid('phone', strlen((string) preg_replace('/\D/', '', $r->phone)) === 10
                ? 'Check the number. Indian mobile numbers start with 6, 7, 8 or 9.'
                : 'Enter a 10-digit mobile number.');
        if (! in_array($r->minutes, Availability::durationsFor(PHP_INT_MAX), true)) {
            throw BookingException::invalid('minutes', 'Pick one of the lengths shown.');
        }

        $station = null;
        if ($r->stationId !== null) {
            $station = $club->stations()->whereKey($r->stationId)->first();
            if (! $station || $station->game !== $r->game) {
                throw BookingException::invalid('station', 'Pick one of the tables shown.');
            }
        }

        $online = $r->source === Booking::ONLINE;
        $window = $online ? $rules->windowDays : $rules->staffWindowDays;
        $dates = OpeningHours::bookableDates($club, $now, $window);
        $date = $r->date->startOfDay();
        if ($date->lessThan($dates[0]) || $date->greaterThan(end($dates))) {
            throw BookingException::invalid('date', "Bookings open {$window} days ahead.");
        }

        if ($online && TodayPause::covers($club, $date, $now)) {
            throw new BookingException('paused', TodayPause::MESSAGE, 'date');
        }

        $hours = OpeningHours::forDate($club, $date)
            ?? throw new BookingException('closed', "We're closed that day.", 'date');
        $start = $r->startsAt;
        $end = $start->addMinutes($r->minutes);
        $offset = $start->getTimestamp() - $hours['opens']->getTimestamp();
        if ($offset < 0 || $offset % ($rules->stepMinutes * 60) !== 0 || $end->greaterThan($hours['closes'])) {
            throw BookingException::invalid('time', 'Pick one of the times shown.');
        }
        if ($start->lessThanOrEqualTo($now)) {
            throw BookingException::invalid('time', 'That time has passed.');
        }

        $mode = $r->game === Game::Ps5 ? ($r->mode ?? PlayerMode::Single) : null;

        return DB::transaction(function () use ($club, $r, $now, $rules, $name, $phone, $station, $online, $start, $end, $mode) {
            Station::where('club_id', $club->id)->where('game', $r->game)->orderBy('id')->lockForUpdate()->get();

            // Read again under the lock: a double submit that waited on the
            // first one gets the first one's booking back.
            if ($repeat = $this->repeat($club, $r)) {
                return $repeat;
            }

            $customer = Customer::where('phone', $phone)->first()
                ?? Customer::createOrFirst(['phone' => $phone], ['name' => $name !== '' ? $name : Customer::UNNAMED]);
            $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();

            if ($online && $customer->blocked_at) {
                throw new BookingException('blocked', 'Please call us to book.');
            }
            if ($online) {
                $upcoming = Booking::where('customer_id', $customer->id)
                    ->where('status', Booking::BOOKED)
                    ->where('starts_at', '>', $now->subMinutes($rules->graceMinutes))
                    ->count();
                if ($upcoming >= $rules->maxUpcomingPerPhone) {
                    throw new BookingException('limit', "This number already has {$rules->maxUpcomingPerPhone} upcoming bookings. Call or WhatsApp us to book more.");
                }
            }

            $station = Availability::freeStation($club, $r->game, $station, $start, $end, $now)
                ?? throw new BookingException('taken', 'Someone just booked that time.');

            // Anyone can type a member's number: that never renames them.
            if ($name !== '' && ! ($online && $customer->isMember())) {
                $customer->update(['name' => $name]);
            }
            $rate = $station->rateFor($mode);

            $booking = new Booking([
                'club_id' => $club->id,
                'station_id' => $station->id,
                'customer_id' => $customer->id,
                'guest_name' => $online && $name !== '' ? $name : null,
                'whatsapp' => $r->whatsapp,
                'code' => $r->code && ! Booking::where('code', $r->code)->exists() ? $r->code : $this->freshCode(),
                'access_token' => $r->accessToken,
                'source' => $online ? Booking::ONLINE : Booking::PHONE,
                'mode' => $mode,
                'starts_at' => $start,
                'ends_at' => $end,
                'quoted_paise' => (int) round($rate->paise_per_hour * $r->minutes / 60),
                'status' => Booking::BOOKED,
                'created_by' => $r->by?->id,
                'created_ip' => $r->ip,
                'request_token' => $r->requestToken,
                'made_offline' => $r->madeOffline,
            ]);
            if ($r->id) {
                $booking->id = $r->id;
            }
            $booking->save();

            Activity::record('booking.created', $booking, $r->by, [
                'code' => $booking->code, 'station' => $station->name, 'source' => $booking->source,
                'starts_at' => $start->format('Y-m-d H:i'), 'minutes' => $r->minutes,
            ]);

            return $booking;
        });
    }

    /**
     * The booking this request already made: a double submit, or the club PC
     * asking again after its answer was lost.
     */
    private function repeat(Club $club, BookingRequest $r): ?Booking
    {
        $repeat = ($r->id ? Booking::find($r->id) : null)
            ?? ($r->requestToken ? Booking::where('request_token', $r->requestToken)->first() : null);

        if ($repeat && $repeat->club_id !== $club->id) {
            throw new BookingException('invalid', 'Please try again.');
        }

        return $repeat;
    }

    private function freshCode(): string
    {
        for ($try = 0; $try < 5; $try++) {
            $code = BookingCode::generate();
            if (! Booking::where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new BookingException('invalid', 'Please try again.');
    }
}
