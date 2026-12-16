<?php

namespace App\Hub;

/**
 * How the club PC talks to the website.
 */
interface HubTransport
{
    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed> the decoded answer
     *
     * @throws HubUnreachable no connection, no answer in time, or a 5xx
     * @throws HubRefused a 4xx answer
     */
    public function send(string $method, string $path, array $body = []): array;
}
