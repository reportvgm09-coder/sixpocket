<?php

namespace App\Counter;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\PlaySession;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Moves a running session to another free station. Time from now is
 * charged at the new station's rate; a PS5 keeps its player count.
 */
final class MoveSession
{
    public function handle(PlaySession $session, Station $to, User $by): void
    {
        DB::transaction(function () use ($session, $to, $by) {
            $session = Locks::runningSession($session);
            if ($session->station_id === $to->id) {
                throw new CounterException("This session is already on {$to->name}.");
            }

            $to = Locks::freeStation($to);
            $current = $session->currentSegment();
            $from = $current->station;
            $mode = $to->game === Game::Ps5 ? ($current->mode ?? PlayerMode::Single) : null;
            $rate = $to->rateFor($mode);

            $current->update(['ended_at' => now()]);
            $session->segments()->create([
                'station_id' => $to->id,
                'mode' => $mode,
                'rate_paise_per_hour' => $rate->paise_per_hour,
                'tax_category_id' => $rate->tax_category_id,
                'started_at' => now(),
            ]);
            $session->update(['station_id' => $to->id]);

            Activity::record('session.moved', $session, $by, ['from' => $from->name, 'to' => $to->name]);
        });
    }
}
