<?php

namespace App\Hub;

use App\Support\Mode;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * What the counter on the club PC says about its link with the website.
 */
final class HubStatus
{
    /** "Back online" is announced to a counter open within this long of the return. */
    private const BACK_ONLINE_SECONDS = 60;

    /**
     * @return array{online: bool, banner: ?string, clock: ?string, stopped: ?string, update_needed: bool, back_online: ?string, back_online_at: ?string}|null
     */
    public static function forCounter(CarbonInterface $now): ?array
    {
        if (Mode::isCloud()) {
            return null;
        }

        $state = HubState::load();
        $online = $state->isOnline($now);

        return [
            'online' => $online,
            'banner' => $online ? null : self::banner($state),
            'clock' => self::clock($state->clockOffsetSeconds),
            'stopped' => $state->stopped === null ? null
                : 'Sync stopped: '.rtrim($state->stopped, '. ').'. The counter still works. Call the developer.',
            'update_needed' => $state->updateNeeded,
            'back_online' => $online ? self::backOnline($state, $now) : null,
            'back_online_at' => $state->backOnlineAt?->format('Y-m-d H:i:s'),
        ];
    }

    private static function banner(HubState $state): string
    {
        if ($state->lastContactAt === null) {
            return "⚠ No internet. The counter works as normal. Online bookings aren't shown, and the website has stopped taking bookings for today.";
        }

        $since = $state->lastContactAt->format('g:i A');

        return "⚠ No internet since {$since}. The counter works as normal. Online bookings made after {$since} aren't shown, and the website has stopped taking bookings for today.";
    }

    private static function clock(int $offset): ?string
    {
        if (abs($offset) <= (int) config('sixpocket.hub.clock_warning_seconds')) {
            return null;
        }

        $minutes = (int) round(abs($offset) / 60);
        $way = $offset > 0 ? 'slow' : 'fast'; // the website is ahead: this PC is behind

        return "This PC's clock is {$minutes} ".Str::plural('minute', $minutes)." {$way}. Bills use this clock. Fix the time in Windows settings.";
    }

    private static function backOnline(HubState $state, CarbonInterface $now): ?string
    {
        if ($state->backOnlineAt === null || $state->backOnlineAt->lt($now->copy()->subSeconds(self::BACK_ONLINE_SECONDS))) {
            return null;
        }

        $n = $state->backOnlineBookings;

        return $n === 0 ? 'Back online.' : "Back online. {$n} new online ".Str::plural('booking', $n).'.';
    }
}
