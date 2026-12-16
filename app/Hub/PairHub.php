<?php

namespace App\Hub;

use App\Models\Bill;
use App\Models\Hub;
use App\Models\HubPairingCode;
use App\Models\PlaySession;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PairHub
{
    public const WRONG_CODE = 'That pairing code is wrong or has expired.';

    public const COUNTER_BUSY = 'Close all running tables and bills on the website counter first.';

    /**
     * Pair a PC with the club its code belongs to. The previous PC is cut off.
     *
     * @return array{hub: Hub, token: string}
     */
    public function handle(string $code, string $name, string $appVersion, CarbonInterface $now): array
    {
        return DB::transaction(function () use ($code, $name, $appVersion, $now) {
            $pairing = HubPairingCode::where('code_hash', HubPairingCode::hash($code))
                ->whereNull('used_at')
                ->where('expires_at', '>', $now)
                ->lockForUpdate()
                ->first();

            if (! $pairing) {
                throw new HubException(self::WRONG_CODE);
            }

            $clubId = $pairing->club_id;

            $busy = PlaySession::where('club_id', $clubId)->whereNull('ended_at')->exists()
                || Bill::where('club_id', $clubId)->where('status', Bill::OPEN)->exists();

            if ($busy) {
                throw new HubException(self::COUNTER_BUSY);
            }

            $pairing->update(['used_at' => $now]);

            Hub::where('club_id', $clubId)->whereNull('revoked_at')->update(['revoked_at' => $now]);

            $token = Str::random(64);
            $hub = Hub::create([
                'club_id' => $clubId,
                'name' => Str::limit(trim($name), 60, ''),
                'token_hash' => hash('sha256', $token),
                'app_version' => Str::limit(trim($appVersion), 20, ''),
                'last_seen_at' => $now,
            ]);

            return ['hub' => $hub, 'token' => $token];
        });
    }
}
