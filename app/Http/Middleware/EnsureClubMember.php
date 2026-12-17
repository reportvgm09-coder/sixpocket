<?php

namespace App\Http\Middleware;

use App\Listeners\NoteSignInTime;
use App\Models\Club;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a user whose login was switched off, who no longer has a role
 * at this club, or whom the owner signed out everywhere since this session
 * began, the next time they open a page.
 */
class EnsureClubMember
{
    public const SWITCHED_OFF = 'You’ve been signed out because this login was switched off. Ask the owner.';

    public const SIGNED_OUT = 'You’ve been signed out on every device. Sign in again.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($why = self::refusal($request, $user))) {
            return self::signOut($request, $why);
        }

        return $next($request);
    }

    /**
     * Why this session can't go on, or null if it can.
     */
    public static function refusal(Request $request, User $user): ?string
    {
        if (self::isSwitchedOff($user)) {
            return self::SWITCHED_OFF;
        }

        if ($user->signed_out_at !== null && $request->hasSession()
            && (int) $request->session()->get(NoteSignInTime::KEY, 0) < $user->signed_out_at->getTimestamp()) {
            return self::SIGNED_OUT;
        }

        return null;
    }

    public static function isSwitchedOff(User $user): bool
    {
        return ! $user->active || ! $user->roleIn(Club::current());
    }

    public static function signOut(Request $request, string $why = self::SWITCHED_OFF): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->withErrors(['login' => $why]);
    }
}
