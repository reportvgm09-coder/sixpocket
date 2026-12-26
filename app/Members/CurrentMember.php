<?php

namespace App\Members;

use App\Models\Club;
use App\Models\MemberLogin;
use App\Models\Membership;
use App\Support\Mode;
use Illuminate\Http\Request;

/**
 * Who is signed in as a member in this browser. Checked against the
 * membership each time, so ending it signs every phone out at once.
 */
final class CurrentMember
{
    public const COOKIE = 'member';

    public static function get(Request $request): ?Membership
    {
        if (! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, self::find($request));
        }

        return $request->attributes->get(self::class);
    }

    public static function signOut(Request $request): void
    {
        MemberLogin::where('token_hash', self::hash($request))->delete();
        $request->attributes->set(self::class, null);
    }

    private static function find(Request $request): ?Membership
    {
        if (! Mode::isCloud() || ! is_string($request->cookie(self::COOKIE))) {
            return null;
        }

        $login = MemberLogin::with('membership.customer')
            ->where('token_hash', self::hash($request))->where('expires_at', '>', now())->first();
        $membership = $login?->membership;
        if (! $membership || $membership->ended_at !== null
            || $membership->club_id !== Club::current()->id
            || $membership->customer->phone !== $login->phone) {
            return null;
        }

        if ($login->last_seen_at->lt(now()->subHour())) {
            $login->update(['last_seen_at' => now()]);
        }

        return $membership;
    }

    private static function hash(Request $request): string
    {
        $token = $request->cookie(self::COOKIE);

        return hash('sha256', is_string($token) ? $token : '');
    }
}
