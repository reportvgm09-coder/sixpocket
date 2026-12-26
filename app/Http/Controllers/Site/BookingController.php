<?php

namespace App\Http\Controllers\Site;

use App\Booking\BookingDetails;
use App\Booking\BookingException;
use App\Booking\BookingRequest;
use App\Booking\BookingRules;
use App\Booking\CancelBooking;
use App\Booking\CreateBooking;
use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Http\Controllers\Controller;
use App\Hub\TodayPause;
use App\Members\CurrentMember;
use App\Models\Booking;
use App\Models\Club;
use App\WhatsApp\SendBookingMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Online booking: the booking sheet's Book button, and the customer's own
 * booking page, which opens only with the booking's long token.
 */
use function Illuminate\Support\defer;

class BookingController extends Controller
{
    public function store(Request $request, CreateBooking $create): JsonResponse
    {
        // Bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return self::refused(BookingException::invalid(null, 'Please try again.'));
        }

        $game = Game::tryFrom((string) $request->input('game'));
        $station = (string) $request->input('station', 'any');
        $date = AvailabilityController::date((string) $request->input('date'));
        $at = self::time((string) $request->input('at'));
        $minutes = filter_var($request->input('minutes'), FILTER_VALIDATE_INT);
        $token = $request->input('request_token');

        if (! $game || ($station !== 'any' && ! ctype_digit($station)) || ! $date || ! $at || $minutes === false
            || ($token !== null && (! is_string($token) || strlen($token) > 64))) {
            return self::refused(BookingException::invalid(null, 'Please pick a time again.'));
        }

        // A member's name and number come from their sign-in, never the form.
        $member = CurrentMember::get($request)?->customer;
        if (! $member && $request->boolean('member')) {
            return self::refused(new BookingException('signed_out', 'You’re signed out. Enter your mobile number to book.'));
        }

        try {
            $booking = $create->handle(Club::current(), new BookingRequest(
                game: $game,
                stationId: $station === 'any' ? null : (int) $station,
                mode: PlayerMode::tryFrom((string) $request->input('mode')),
                date: $date,
                startsAt: $at,
                minutes: $minutes,
                name: $member ? '' : (string) $request->input('name'),
                phone: $member ? $member->phone : (string) $request->input('phone'),
                source: Booking::ONLINE,
                ip: $request->ip(),
                requestToken: $token,
            ), now());
        } catch (BookingException $e) {
            return self::refused($e);
        }

        // After the answer: the customer never waits for WhatsApp.
        defer(fn () => app(SendBookingMessage::class)->handle($booking, now()));

        return response()->json(BookingDetails::for($booking), 201);
    }

    public function show(Request $request, string $code): Response
    {
        $booking = self::find($request, $code);

        return response()
            ->view('site.booking', [
                'booking' => $booking,
                'details' => BookingDetails::for($booking),
                'heldMinutes' => BookingRules::current()->graceMinutes,
                'canCancel' => $canCancel = $booking->status === Booking::BOOKED && now()->lessThan($booking->starts_at)
                    && ! CancelBooking::pausedFor($booking, now()),
                'cancelNote' => ! $canCancel && $booking->status === Booking::BOOKED && now()->lessThan($booking->starts_at)
                    ? TodayPause::CANCEL : null,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function cancel(Request $request, string $code, CancelBooking $cancel): RedirectResponse
    {
        $booking = self::find($request, $code);
        $back = $request->input('from') === 'account' ? route('member.account') : $booking->url();

        try {
            $cancel->handle($booking, now());
        } catch (BookingException $e) {
            return redirect($back)->with('error', $e->getMessage());
        }

        return redirect($back)->with('status', 'Booking cancelled.');
    }

    public function calendar(Request $request, string $code): Response
    {
        $booking = self::find($request, $code)->load('station', 'club');
        $tz = config('app.timezone');
        $url = $booking->url();
        $club = $booking->club;
        $text = fn (string $value) => addcslashes($value, ',;\\');

        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//The Six Pocket//Booking//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VTIMEZONE', "TZID:{$tz}", 'BEGIN:STANDARD', 'DTSTART:19700101T000000',
            'TZOFFSETFROM:+0530', 'TZOFFSETTO:+0530', 'TZNAME:IST', 'END:STANDARD', 'END:VTIMEZONE',
            'BEGIN:VEVENT',
            "UID:{$booking->code}@sixpocket.in",
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            "DTSTART;TZID={$tz}:".$booking->starts_at->format('Ymd\THis'),
            "DTEND;TZID={$tz}:".$booking->ends_at->format('Ymd\THis'),
            'SUMMARY:'.$text("{$booking->station->name} at {$club->name}"),
            ...($club->address ? ['LOCATION:'.$text(str_replace("\n", ', ', $club->address))] : []),
            'DESCRIPTION:'.$text("Booking {$booking->code}. Pay at the club. {$url}"),
            "URL:{$url}",
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return response(implode("\r\n", $lines)."\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$booking->code}.ics\"",
        ]);
    }

    /**
     * The booking for a code and its token, or 404 for anything else.
     */
    private static function find(Request $request, string $code): Booking
    {
        $booking = Booking::where('code', $code)->where('club_id', Club::current()->id)->first();
        $token = (string) $request->input('k', '');

        abort_unless($booking && hash_equals($booking->access_token, $token), 404);

        return $booking;
    }

    private static function time(string $value): ?CarbonImmutable
    {
        $at = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)
            ? CarbonImmutable::createFromFormat('Y-m-d H:i', $value, config('app.timezone'))
            : null;

        return $at && $at->format('Y-m-d H:i') === $value ? $at->startOfMinute() : null;
    }

    private static function refused(BookingException $e): JsonResponse
    {
        return response()->json(['error' => $e->reason, 'message' => $e->getMessage(), 'field' => $e->field], 422);
    }
}
