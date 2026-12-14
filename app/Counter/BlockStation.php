<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Station;
use App\Models\StationBlock;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Takes a free station out of use, until a time or until staff unblock it.
 */
final class BlockStation
{
    public function handle(Station $station, User $by, string $reason, ?CarbonInterface $until): StationBlock
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new CounterException('Say why the station is blocked.');
        }
        if ($until && $until->lessThanOrEqualTo(now())) {
            throw new CounterException('Pick a time later than now.');
        }

        return DB::transaction(function () use ($station, $by, $reason, $until) {
            $station = Locks::freeStation($station);

            $block = $station->blocks()->create([
                'starts_at' => now(), 'ends_at' => $until, 'reason' => $reason, 'user_id' => $by->id,
            ]);

            Activity::record('station.blocked', $station, $by, [
                'block' => $block->id, 'reason' => $reason, 'until' => $until?->toIso8601String(),
            ]);

            return $block;
        });
    }
}
