<?php

namespace Tests\Support;

use App\Hub\HubTransport;
use App\Hub\HubUnreachable;

/**
 * No internet: every request fails to connect.
 */
class DeadTransport implements HubTransport
{
    public function send(string $method, string $path, array $body = []): array
    {
        throw new HubUnreachable('Could not connect to the website.');
    }
}
