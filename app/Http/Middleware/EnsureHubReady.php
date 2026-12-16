<?php

namespace App\Http\Middleware;

use App\Hub\HubState;
use App\Support\Mode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the club PC, nothing works until it is paired with the website, and
 * nothing works once another PC has taken over. Does nothing on the website.
 */
class EnsureHubReady
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Mode::isCloud() || $request->is('setup')) {
            return $next($request);
        }

        $state = HubState::load();

        if ($state->replaced) {
            return response()->view('hub.replaced', [], 409);
        }
        if (! $state->isPaired()) {
            return redirect('/setup');
        }

        return $next($request);
    }
}
