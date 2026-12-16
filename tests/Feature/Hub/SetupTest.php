<?php

use App\Hub\HubState;
use App\Hub\HubTransport;
use App\Hub\IssuePairingCode;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Support\DeadTransport;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->club = readyClub();
    User::factory()->staff($this->club)->create(['phone' => '+919123456789']);
    app()->instance(HubTransport::class, new InProcessTransport);
});

it('pairs from the setup screen, downloads the club and lets staff sign in', function () {
    $code = app(IssuePairingCode::class)->handle($this->club, now());

    onHub(fn () => $this->get('/setup')->assertOk()
        ->assertSee('value="https://www.sixpocket.in"', false)
        ->assertSee('Connecting… downloading tables, prices, staff logins and bookings'));

    onHub(fn () => $this->post('/setup', ['website' => 'https://www.sixpocket.in', 'code' => strtolower($code)])->assertRedirect('/login'));

    onHub(function () {
        expect(Station::count())->toBe(6)
            ->and(HubState::load()->isPaired())->toBeTrue()
            ->and(HubState::load()->clubId)->toBe($this->club->id);

        $this->post('/login', ['login' => '91234 56789', 'password' => 'password'])->assertRedirect('/counter');
        $this->get('/setup')->assertRedirect('/counter'); // already paired and signed in
    });

    expect($this->club->fresh()->hasHub())->toBeTrue();
});

it('shows the website refusal on the setup screen', function () {
    // the website's answer comes from a request inside this one, so the redirect is followed by hand
    onHub(function () {
        $this->post('/setup', ['website' => 'https://www.sixpocket.in', 'code' => 'WXYZ-2345'])->assertRedirect('/setup');
        $this->get('/setup')->assertSee('That pairing code is wrong or has expired.')->assertSee('value="WXYZ-2345"', false);
    });

    onHub(fn () => expect(HubState::load()->isPaired())->toBeFalse());
});

it('says so when the website cannot be reached', function () {
    app()->instance(HubTransport::class, new DeadTransport);

    onHub(function () {
        $this->post('/setup', ['website' => 'https://www.sixpocket.in', 'code' => 'WXYZ-2345'])->assertRedirect('/setup');
        $this->get('/setup')->assertSee('Can’t reach the website');
    });
});

it('only pairs over https, apart from a website on this machine', function () {
    // the pairing code, the PC's token and the staff logins travel on this link
    onHub(function () {
        $this->post('/setup', ['website' => 'http://www.sixpocket.in', 'code' => 'WXYZ-2345'])->assertRedirect('/setup');
        $this->get('/setup')->assertSee('Enter the website address, starting with https://');
        expect(HubState::load()->isPaired())->toBeFalse();
    });

    $code = app(IssuePairingCode::class)->handle($this->club, now());
    onHub(fn () => $this->post('/setup', ['website' => 'http://127.0.0.1:8000', 'code' => $code])->assertRedirect('/login'));
});

it('sends every page to setup until the PC is paired', function () {
    onHub(function () {
        $this->get('/counter')->assertRedirect('/setup');
        $this->get('/login')->assertRedirect('/setup');
    });

    // the website itself is never affected
    $this->get('/login')->assertOk();
    $this->get('/setup')->assertNotFound();
});
