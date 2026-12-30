<?php

namespace App\Counter;

use App\Enums\PlayerMode;
use App\Models\Club;
use App\Models\PlaySession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What staff can do to a table and its bill, by name, so the counter and the
 * website's request to the club PC run exactly the same thing. The input is
 * plain values that travel as JSON.
 */
final class Actions
{
    public const COUNTER = 'counter';

    public const WEBSITE = 'website';

    private const HANDLERS = [
        'start' => 'start',
        'players' => 'players',
    ];

    /**
     * @param  array<string, mixed>  $input
     * @param  CarbonInterface  $at  when the button was pressed
     * @param  string  $from  self::COUNTER or self::WEBSITE
     * @return array<string, mixed> plain values: what the screen says next
     */
    public function run(string $name, array $input, User $by, CarbonInterface $at, string $from = self::COUNTER): array
    {
        $handler = self::HANDLERS[$name] ?? throw new CounterException('The club PC app can’t do that yet. Update it.');

        return $this->{$handler}(Club::current(), $input, $by, $at, $from);
    }

    private function start(Club $club, array $in, User $by, CarbonInterface $at, string $from): array
    {
        $station = $club->stations()->findOrFail($in['station_id'] ?? null);
        $session = app(StartMatch::class)->handle($station, $by, new MatchStart(
            match: (string) ($in['match'] ?? ''),
            bookingId: $in['booking_id'] ?? null,
            code: $in['code'] ?? null,
            codeSkipped: (bool) ($in['code_skipped'] ?? false),
            lateArrival: (bool) ($in['late_arrival'] ?? false),
            players: self::customers($in),
            mode: PlayerMode::tryFrom((string) ($in['mode'] ?? '')),
            minutes: (int) ($in['minutes'] ?? 0) ?: null,
            until: isset($in['until']) ? CarbonImmutable::parse($in['until']) : null,
            allowClash: (bool) ($in['allow_clash'] ?? false),
            at: $at,
        ), $from);

        $who = $session->match_kind === PlaySession::MEMBERS ? $session->playersLabel() : $session->customer_name;

        return ['text' => "{$station->name} started".($who ? " · {$who}" : '').'.'];
    }

    private function players(Club $club, array $in, User $by): array
    {
        $session = PlaySession::where('club_id', $club->id)->findOrFail($in['session_id'] ?? null);
        app(MatchPlayers::class)->set($session, self::customers($in), $by);

        return ['text' => 'Players changed: '.$session->fresh()->playersLabel().'.'];
    }

    /** @return list<?int> null is a guest */
    private static function customers(array $in): array
    {
        return array_map(fn ($id) => $id === null ? null : (int) $id, array_values((array) ($in['players'] ?? [])));
    }
}
