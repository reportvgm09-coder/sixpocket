<?php

namespace App\Http\Controllers\Hub;

use App\Booking\BookingException;
use App\Booking\BookingRequest;
use App\Booking\CreateBooking;
use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Http\Controllers\Controller;
use App\Models\Hub;
use App\Models\User;
use App\Sync\SyncRow;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A phone booking taken at the counter while the PC is online. The website
 * decides, with its own locks, like any booking. The PC picks the id, code and
 * link token, so a lost answer followed by an offline save is still one booking.
 */
class PhoneBookingController extends Controller
{
    public function __invoke(Request $request, CreateBooking $create): JsonResponse
    {
        /** @var Hub $hub */
        $hub = $request->attributes->get('hub');
        $club = $hub->club;

        $data = $request->validate([
            'id' => ['required', 'ulid'],
            'code' => ['required', 'string', 'regex:/^SP-[2-9A-HJKMNP-Z]{4}$/'],
            'access_token' => ['required', 'string', 'alpha_num', 'size:40'],
            'request_token' => ['required', 'string', 'max:64'],
            'game' => ['required', Rule::enum(Game::class)],
            'station' => ['nullable', 'integer'],
            'mode' => ['nullable', Rule::enum(PlayerMode::class)],
            'date' => ['required', 'date_format:Y-m-d'],
            'at' => ['required', 'date_format:Y-m-d H:i'],
            'minutes' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:20'],
            'whatsapp' => ['sometimes', 'boolean'],
            'user_id' => ['required', 'integer'],
        ]);

        $by = User::find($data['user_id']);
        abort_unless($by && $by->active && $by->roleIn($club) !== null, 403);

        try {
            $booking = $create->handle($club, new BookingRequest(
                game: Game::from($data['game']),
                stationId: $data['station'] ?? null,
                mode: isset($data['mode']) ? PlayerMode::from($data['mode']) : null,
                date: CarbonImmutable::parse($data['date']),
                startsAt: CarbonImmutable::parse($data['at']),
                minutes: (int) $data['minutes'],
                name: $data['name'],
                phone: $data['phone'],
                source: 'phone',
                by: $by,
                requestToken: $data['request_token'],
                id: $data['id'],
                code: $data['code'],
                accessToken: $data['access_token'],
                whatsapp: (bool) ($data['whatsapp'] ?? true),
            ), now());
        } catch (BookingException $e) {
            return response()->json(['error' => $e->reason, 'message' => $e->getMessage(), 'field' => $e->field], 422);
        }

        return response()->json(['booking' => SyncRow::snapshot('bookings', $booking)], 201);
    }
}
