<?php

namespace App\Hub;

use App\Booking\BookingCode;
use App\Models\Club;
use App\Models\HubPairingCode;
use Carbon\CarbonInterface;

final class IssuePairingCode
{
    /**
     * A one-time code the club PC types in to pair, shown as XXXX-XXXX.
     */
    public function handle(Club $club, CarbonInterface $now, bool $force = false): string
    {
        if (! $force) {
            ReplaceWarning::check($club, $now);
        }

        $alphabet = BookingCode::ALPHABET;
        $raw = '';
        for ($i = 0; $i < 8; $i++) {
            $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        HubPairingCode::create([
            'club_id' => $club->id,
            'code_hash' => HubPairingCode::hash($raw),
            'expires_at' => $now->copy()->addMinutes((int) config('sixpocket.hub.pairing_code_minutes')),
        ]);

        return substr($raw, 0, 4).'-'.substr($raw, 4);
    }
}
