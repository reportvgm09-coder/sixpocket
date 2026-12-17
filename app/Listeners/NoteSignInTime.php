<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;

/**
 * Notes when this session signed in, so "sign out everywhere" can end the
 * sessions that began before it.
 */
class NoteSignInTime
{
    public const KEY = 'signed_in_at';

    public function handle(Login $event): void
    {
        if (app()->bound('session') && request()->hasSession()) {
            request()->session()->put(self::KEY, now()->getTimestamp());
        }
    }
}
