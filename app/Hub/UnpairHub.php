<?php

namespace App\Hub;

use App\Models\Club;
use App\Models\Hub;
use Carbon\CarbonInterface;

final class UnpairHub
{
    /**
     * Cut the club PC off; the website counter takes over again.
     */
    public function handle(Club $club, CarbonInterface $now, bool $force = false): void
    {
        if (! $force) {
            ReplaceWarning::check($club, $now, 'Disconnecting');
        }

        Hub::where('club_id', $club->id)->whereNull('revoked_at')->update(['revoked_at' => $now]);
    }
}
