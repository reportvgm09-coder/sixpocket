<?php

namespace App\Members;

use App\Models\Club;
use App\Models\Customer;
use App\Models\LoginCode;
use App\Models\MemberLogin;
use App\Models\Membership;
use Illuminate\Support\Str;

/**
 * Checks a sign-in code and, when it is right, signs that browser in.
 */
final class CheckLoginCode
{
    /**
     * @param  ?int  $loginId  the request this browser made
     * @return ?string the token for the member's cookie, or null when refused
     */
    public function handle(Club $club, ?int $loginId, string $typed): ?string
    {
        // The try is counted before the code is looked at, so many at once
        // can't get more than five.
        $open = LoginCode::whereKey($loginId)->whereNull('used_at')
            ->where('tries', '<', config('sixpocket.members.code_tries'))
            ->where('sent_at', '>=', now()->subMinutes(config('sixpocket.members.code_minutes')))
            ->increment('tries');
        $login = $open ? LoginCode::find($loginId) : null;

        if (! $login || ! hash_equals((string) $login->code_hash, $login->hashOf(preg_replace('/\D/', '', $typed)))) {
            return null;
        }
        if (! LoginCode::whereKey($login->id)->whereNull('used_at')->update(['used_at' => now()])) {
            return null;
        }

        $customer = Customer::where('phone', $login->phone)->first();
        $membership = $customer ? Membership::current($club, $customer) : null;
        if (! $membership) {
            return null;
        }

        $token = Str::random(60);
        MemberLogin::create([
            'membership_id' => $membership->id,
            'phone' => $login->phone,
            'token_hash' => hash('sha256', $token),
            'last_seen_at' => now(),
            'expires_at' => now()->addDays(config('sixpocket.members.signed_in_days')),
        ]);

        return $token;
    }
}
