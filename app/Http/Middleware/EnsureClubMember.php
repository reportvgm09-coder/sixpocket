<?php

namespace App\Http\Middleware;

use App\Models\Club;
use Closure;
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

        if ($user && (! $user->active || ! $user->roleIn(Club::current()))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->withErrors([
                'login' => 'You’ve been signed out because this login was switched off. Ask the owner.',
            ]);
        }

        return $next($request);
    }
}
