<?php

namespace App\Hub;

use App\Booking\BookingCode;
use App\Booking\BookingException;
use App\Booking\BookingRequest;
use App\Booking\CreateBooking;
use App\Booking\OpeningHours;
use App\Models\Booking;
use App\Models\Club;
use App\Sync\SyncRow;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * A phone booking taken at the counter on the club PC. The website decides
 * while it can be reached, with the same locks as every online booking. When
 * it can't, a booking for today is saved on the PC (walk-ins only affect
 * today) and later days wait for the internet.
 */
final class PhoneBookings
{
    public const OFFLINE = "No internet. Bookings for later days need the internet. Note the caller's number and book them when it's back.";

    public function __construct(private HubTransport $transport, private CreateBooking $create) {}

    public function create(Club $club, BookingRequest $r, CarbonInterface $now): Booking
    {
        // The PC picks the id, code and link token, so a lost answer followed
        // by an offline save is still one booking.
        $r = $this->withKeys($r);

        try {
            $answer = $this->transport->send('POST', 'api/hub/bookings', [
                'id' => $r->id,
                'code' => $r->code,
                'access_token' => $r->accessToken,
                'request_token' => $r->requestToken,
                'game' => $r->game->value,
                'station' => $r->stationId,
                'mode' => $r->mode?->value,
                'date' => $r->date->toDateString(),
                'at' => $r->startsAt->format('Y-m-d H:i'),
                'minutes' => $r->minutes,
                'name' => $r->name,
                'phone' => $r->phone,
                'whatsapp' => $r->whatsapp,
                'user_id' => $r->by?->id,
            ]);
        } catch (HubRefused $e) {
            if ($e->status === 422) {
                throw new BookingException($e->error, $e->getMessage(), $e->field);
            }

            throw new BookingException('refused', "The website didn't take this booking: ".rtrim($e->getMessage(), '.').'. Call the developer.');
        } catch (HubUnreachable) {
            if (! $r->date->isSameDay(OpeningHours::businessDate($club, $now))) {
                throw new BookingException('offline', self::OFFLINE, 'date');
            }

            return $this->create->handle($club, $this->offline($r), $now);
        }

        SyncRow::apply('bookings', $answer['booking'], false);

        return Booking::findOrFail($answer['booking']['id']);
    }

    private function withKeys(BookingRequest $r): BookingRequest
    {
        return $this->copy($r, [
            'id' => $r->id ?? strtolower((string) Str::ulid()),
            'code' => $r->code ?? $this->unusedCode(),
            'accessToken' => $r->accessToken ?? Str::random(40),
            'requestToken' => $r->requestToken ?? (string) Str::uuid(),
        ]);
    }

    private function offline(BookingRequest $r): BookingRequest
    {
        return $this->copy($r, ['madeOffline' => true]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function copy(BookingRequest $r, array $changes): BookingRequest
    {
        return new BookingRequest(...array_merge(get_object_vars($r), $changes));
    }

    private function unusedCode(): string
    {
        do {
            $code = BookingCode::generate();
        } while (Booking::where('code', $code)->exists());

        return $code;
    }
}
