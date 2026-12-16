<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 unless the app runs in the given mode (mode:cloud or mode:hub).
 * Routes are registered in both modes and guarded here, per request.
 */
class OnlyInMode
{
    public function handle(Request $request, Closure $next, string $mode): Response
    {
        abort_unless(config('sixpocket.mode', 'cloud') === $mode, 404);

        return $next($request);
    }
}
