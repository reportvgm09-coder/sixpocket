<?php

use App\Hub\HubState;
use App\Hub\HubTransport;
use App\Hub\IssuePairingCode;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    useHubDatabase();
    $this->club = onCloud(fn () => readyClub());
});

it('pairs with a website on this machine, and leaves a paired PC alone', function () {
    app()->instance(HubTransport::class, new InProcessTransport);
    $code = onCloud(fn () => app(IssuePairingCode::class)->handle($this->club, now()));

    onHub(function () use ($code) {
        $this->artisan('sixpocket:hub-join', ['website' => 'http://127.0.0.1:8000', 'code' => $code])->assertSuccessful();
        expect(HubState::load()->isPaired())->toBeTrue();
        $this->artisan('sixpocket:hub-join', ['website' => 'http://127.0.0.1:8000', 'code' => 'none'])
            ->expectsOutput('Already paired.')->assertSuccessful();
    });
});

it('refuses a website elsewhere, a wrong code, and running on the website', function () {
    app()->instance(HubTransport::class, new InProcessTransport);

    onHub(function () {
        $this->artisan('sixpocket:hub-join', ['website' => 'http://example.com', 'code' => 'ABCD-EFGH'])->assertFailed();
        $this->artisan('sixpocket:hub-join', ['website' => 'http://127.0.0.1:8000', 'code' => 'ABCD-EFGH'])
            ->expectsOutput('That pairing code is wrong or has expired.')->assertFailed();
        expect(HubState::load()->isPaired())->toBeFalse();
    });
    onCloud(fn () => $this->artisan('sixpocket:hub-join', ['website' => 'http://127.0.0.1:8000', 'code' => 'x'])->assertFailed());
});
