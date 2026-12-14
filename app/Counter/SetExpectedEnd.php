<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\PlaySession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Sets or clears how long a group expects to play.
 */
final class SetExpectedEnd
{
    public function handle(PlaySession $session, ?CarbonInterface $until, User $by): void
    {
        if ($until && $until->lessThanOrEqualTo(now())) {
            throw new CounterException('Pick a time later than now.');
        }

        DB::transaction(function () use ($session, $until, $by) {
            $session = Locks::runningSession($session);
            $session->update(['expected_end_at' => $until]);

            Activity::record('session.expected_end_set', $session, $by, ['until' => $until?->toIso8601String()]);
        });
    }
}
