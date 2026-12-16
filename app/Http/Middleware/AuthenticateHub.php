<?php

namespace App\Http\Middleware;

use App\Models\Hub;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The club PC signs every request with its bearer token. The matching hub is
 * put on the request as the "hub" attribute.
 */
class AuthenticateHub
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $hub = $token === '' ? null : Hub::where('token_hash', hash('sha256', $token))->first();

        if (! $hub) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        if ($hub->isRevoked()) {
            return response()->json(['error' => 'replaced'], 401);
        }

        $request->attributes->set('hub', $hub);

        return $next($request);
    }
}
