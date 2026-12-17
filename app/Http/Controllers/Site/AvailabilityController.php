<?php

namespace App\Http\Controllers\Site;

use App\Booking\Availability;
use App\Booking\BookingRules;
use App\Booking\OpeningHours;
use App\Enums\Game;
use App\Http\Controllers\Controller;
use App\Hub\TodayPause;
use App\Models\Club;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The start times the booking sheet offers. The phone only shows this
 * answer; the booking itself is checked again on the server.
 */
class AvailabilityController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $club = Club::current();
        $rules = BookingRules::current();
        $now = now();

        $game = Game::tryFrom((string) $request->query('game'));
        if (! $game) {
            return self::invalid('Pick a game.');
        }

        $station = null;
        $stationParam = (string) $request->query('station', 'any');
        if ($stationParam !== 'any') {
            $station = ctype_digit($stationParam) ? $club->stations()->whereKey((int) $stationParam)->first() : null;
            if (! $station || $station->game !== $game) {
                return self::invalid('Pick one of the tables shown.');
            }
        }

        $date = self::date((string) $request->query('date'));
        if (! $date) {
            return self::invalid('Pick one of the days shown.');
        }
        $dates = array_map(fn ($d) => $d->toDateString(), OpeningHours::bookableDates($club, $now, $rules->windowDays));
        if (! in_array($date->toDateString(), $dates, true)) {
            return self::invalid("Bookings open {$rules->windowDays} days ahead.");
        }

        if (TodayPause::covers($club, $date, $now)) {
            return response()->json([
                'date' => $date->toDateString(),
                'times' => [],
                'durations' => Availability::durationsFor(PHP_INT_MAX),
                'paused' => true,
                'message' => TodayPause::MESSAGE,
            ])->header('Cache-Control', 'no-store, private');
        }

        $closed = OpeningHours::forDate($club, $date) === null;
        $times = array_map(fn (array $slot) => [
            'at' => $slot['at']->format('Y-m-d H:i'),
            'label' => $slot['at']->format('g:i A'),
            'after_midnight' => $slot['after_midnight'],
            'max_minutes' => $slot['max_minutes'],
        ], Availability::startTimes($club, $game, $station, $date, $now));

        return response()->json([
            'date' => $date->toDateString(),
            'times' => $times,
            'durations' => Availability::durationsFor(PHP_INT_MAX),
            'paused' => false,
            'message' => $closed ? (OpeningHours::closedNote($club, $date) ?? "We're closed that day.") : null,
        ])->header('Cache-Control', 'no-store, private');
    }

    public static function date(string $value): ?CarbonImmutable
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $value, config('app.timezone'))
            : null;

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function invalid(string $message): JsonResponse
    {
        return response()->json(['error' => 'invalid', 'message' => $message], 422);
    }
}
