<?php

namespace Tests\Support;

use App\Hub\HubUnreachable;

/**
 * The request reaches the website and is handled there, but the answer is
 * lost on the way back.
 */
class LosingTransport extends InProcessTransport
{
    public function send(string $method, string $path, array $body = []): array
    {
        $this->requests[] = "{$method} {$path}";
        $this->call($method, $path, $body);

        throw new HubUnreachable('The answer was lost.');
    }
}
