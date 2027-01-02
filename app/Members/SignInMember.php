<?php

namespace App\Members;

use App\Models\Club;
use App\Models\Customer;
use App\Models\MemberLogin;
use App\Models\Membership;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Signs a browser in with a member's number and their login code. A number
 * that isn't a member's gets the same answer as a wrong code.
 */
final class SignInMember
{
    public const WRONG = 'That number and code don’t match. Check them, or ask the club for a new code.';

    public const TOO_MANY = 'Too many tries. Please wait a while, or book as a guest.';

    /**
     * @param  string  $phone  as stored
     * @return string the token for the member's cookie
     *
     * @throws LoginRefused
     */
    public function handle(Club $club, string $phone, string $typed, string $ip): string
    {
        $limits = config('sixpocket.members');
        $seconds = $limits['tries_minutes'] * 60;
        $byIp = 'member-login-ip:'.$ip;

        // Counting first and looking after keeps many at once honest.
        if (RateLimiter::hit($byIp, $seconds) > $limits['tries_per_connection']
            || RateLimiter::hit(self::phoneKey($phone), $seconds) > $limits['tries_per_number']) {
            throw new LoginRefused(self::TOO_MANY);
        }

        $membership = $this->find($club, $phone, (string) preg_replace('/\D/', '', $typed));
        if (! $membership) {
            throw new LoginRefused(self::WRONG);
        }

        // Only wrong tries add up: the club's Wi-Fi is one connection for everyone.
        RateLimiter::decrement($byIp, $seconds);
        self::forgetTries($phone);

        $token = Str::random(60);
        MemberLogin::create([
            'membership_id' => $membership->id,
            'phone' => $phone,
            'token_hash' => hash('sha256', $token),
            'last_seen_at' => now(),
            'expires_at' => now()->addDays($limits['signed_in_days']),
        ]);

        return $token;
    }

    public static function forgetTries(string $phone): void
    {
        RateLimiter::clear(self::phoneKey($phone));
    }

    private function find(Club $club, string $phone, string $code): ?Membership
    {
        $open = (Customer::where('phone', $phone)->first()?->openMemberships($club->id) ?? collect())
            ->whereNotNull('code_hash');
        if ($open->isEmpty()) {
            Hash::make($code); // takes as long as checking one, so the speed gives nothing away

            return null;
        }

        return $open->first(fn (Membership $m) => Hash::check($code, $m->code_hash));
    }

    private static function phoneKey(string $phone): string
    {
        return 'member-login-phone:'.$phone;
    }
}
