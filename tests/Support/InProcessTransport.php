<?php

namespace Tests\Support;

use App\Hub\HubRefused;
use App\Hub\HubState;
use App\Hub\HubTransport;
use App\Hub\HubUnreachable;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

/**
 * The website, reached without a network: the request runs against the
 * website's database in this same test.
 */
class InProcessTransport implements HubTransport
{
    /** Seconds the website's clock is ahead of the PC's. */
    public int $websiteClockAhead = 0;

    /** @var list<string> */
    public array $requests = [];

    public function send(string $method, string $path, array $body = []): array
    {
        $this->requests[] = "{$method} {$path}";

        return self::answer($this->call($method, $path, $body));
    }

    protected function call(string $method, string $path, array $body): TestResponse
    {
        $token = HubState::load()->token();

        return onCloud(function () use ($method, $path, $body, $token) {
            $pcNow = Carbon::getTestNow();
            if ($this->websiteClockAhead !== 0) {
                Carbon::setTestNow(now()->addSeconds($this->websiteClockAhead));
            }

            try {
                return test()->json($method, '/'.ltrim($path, '/'), $body, $token ? ['Authorization' => 'Bearer '.$token] : []);
            } finally {
                Carbon::setTestNow($pcNow);
            }
        });
    }

    public static function answer(TestResponse $response): array
    {
        $status = $response->status();

        if ($status >= 500) {
            throw new HubUnreachable("The website answered {$status}.");
        }
        if ($status >= 400) {
            throw new HubRefused($status, (string) ($response->json('error') ?? 'refused'), (string) ($response->json('message') ?? ''), $response->json('field'));
        }

        return $response->json() ?? [];
    }
}
