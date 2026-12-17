<?php

namespace App\Http\Middleware;

use App\Models\Club;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a user whose login was switched off, or who no longer has a
 * role at this club, the next time they open a page.
 */
class EnsureClubMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && self::isSwitchedOff($user)) {
            return self::signOut($request);
        }

        return $next($request);
    }

    public static function isSwitchedOff(User $user): bool
    {
        return ! $user->active || ! $user->roleIn(Club::current());
    }

    public static function signOut(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->withErrors([
            'login' => 'You’ve been signed out because this login was switched off. Ask the owner.',
        ]);
    }
}
