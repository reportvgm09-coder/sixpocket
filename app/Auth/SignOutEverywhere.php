<?php

namespace App\Auth;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Ends every session and every "keep me signed in" device for a login, on
 * the website and, once it syncs, on the club PC (admin design, 9.8).
 */
final class SignOutEverywhere
{
    public function handle(User $user, User $by): void
    {
        $user->forceFill([
            'signed_out_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();

        Activity::record('user.signed_out_everywhere', $user, $by);
    }
}
