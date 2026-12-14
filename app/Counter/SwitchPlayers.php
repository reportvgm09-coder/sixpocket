<?php

namespace App\Counter;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Switches a PS5 between 1 and 2 players. Time from now is charged at the
 * new rate.
 */
final class SwitchPlayers
{
    public function handle(PlaySession $session, PlayerMode $mode, User $by): void
    {
        DB::transaction(function () use ($session, $mode, $by) {
            $session = Locks::runningSession($session);
            $current = $session->currentSegment();
            $station = $current->station;

            if ($station->game !== Game::Ps5) {
                throw new CounterException('Only a PS5 has a 1 or 2 player rate.');
            }
            if ($current->mode === $mode) {
                throw new CounterException("{$station->name} is already on {$mode->label()}.");
            }

            $rate = $station->rateFor($mode);
            $current->update(['ended_at' => now()]);
            $session->segments()->create([
                'station_id' => $station->id,
                'mode' => $mode,
                'rate_paise_per_hour' => $rate->paise_per_hour,
                'tax_category_id' => $rate->tax_category_id,
                'started_at' => now(),
            ]);

            Activity::record('session.players_switched', $session, $by, [
                'station' => $station->name, 'from' => $current->mode->value, 'to' => $mode->value,
            ]);
        });
    }
}
