<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The desktop app's internal routes (/_native/...) only make sense inside the
 * app, where NativePHP checks its own secret. Everywhere else, the website
 * included, they stay shut.
 */
class CloseNativeRoutes
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('_native', '_native/*') && ! config('nativephp-internal.running')) {
            abort(403);
        }

        return $next($request);
    }
}
