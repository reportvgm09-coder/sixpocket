<?php

namespace App\Hub;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class HttpHubTransport implements HubTransport
{
    /** A snapshot or a full batch can take longer than a phone booking's wait. */
    private const LONG_TIMEOUT_SECONDS = 30;

    public function send(string $method, string $path, array $body = []): array
    {
        $state = HubState::load();
        $path = ltrim($path, '/');
        $timeout = $path === 'api/hub/bookings' ? (int) config('sixpocket.hub.answer_timeout_seconds') : self::LONG_TIMEOUT_SECONDS;

        $request = Http::baseUrl((string) $state->website)
            ->acceptJson()
            ->connectTimeout(min(5, $timeout))
            ->timeout($timeout);
        if ($token = $state->token()) {
            $request = $request->withToken($token);
        }

        try {
            $response = $request->send(strtoupper($method), $path, $method === 'GET' ? ['query' => $body] : ['json' => $body]);
        } catch (ConnectionException $e) {
            throw new HubUnreachable($e->getMessage(), previous: $e);
        }

        if ($response->serverError()) {
            throw new HubUnreachable("The website answered {$response->status()}.");
        }
        if ($response->clientError()) {
            throw new HubRefused($response->status(), (string) ($response->json('error') ?? 'refused'), (string) ($response->json('message') ?? ''), $response->json('field'));
        }

        return $response->json() ?? [];
    }
}
