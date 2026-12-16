<?php

use App\Http\Middleware\AuthenticateHub;
use App\Http\Middleware\CloseNativeRoutes;
use App\Http\Middleware\EnsureClubMember;
use App\Http\Middleware\EnsureHubReady;
use App\Http\Middleware\OnlyInMode;
use App\Models\Club;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'club.member' => EnsureClubMember::class,
            'hub.auth' => AuthenticateHub::class,
            'mode' => OnlyInMode::class,
        ]);
        // The desktop app's internal routes stay shut outside the app.
        $middleware->prepend(CloseNativeRoutes::class);
        // On the club PC, pairing comes before signing in.
        $middleware->web(append: [EnsureHubReady::class]);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureHubReady::class);
        // The PC's rate limit is per PC, so the PC must be known before throttling.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: AuthenticateHub::class);
        $middleware->redirectUsersTo(
            fn (Request $request) => $request->user()->roleIn(Club::current())?->homePath() ?? '/',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
