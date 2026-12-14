<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ends a station's block now.
 */
final class UnblockStation
{
    public function handle(Station $station, User $by): void
    {
        DB::transaction(function () use ($station, $by) {
            $station = Station::whereKey($station->id)->lockForUpdate()->firstOrFail();
            $block = $station->activeBlock() ?? throw new CounterException("{$station->name} isn't blocked.");

            $block->update(['ends_at' => now()]);

            Activity::record('station.unblocked', $station, $by, ['block' => $block->id]);
        });
    }
}
