<?php

use App\Counter\OpenCafeBill;
use App\Hub\HubException;
use App\Hub\IssuePairingCode;
use App\Hub\PairHub;
use App\Hub\UnpairHub;
use App\Models\Club;
use App\Models\Hub;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
});

function pair(array $overrides = []): TestResponse
{
    return test()->postJson('/api/hub/pair', $overrides + ['name' => 'Counter PC', 'app_version' => '1.0.0']);
}

it('pairs a PC with a code and keeps only a hash of its token', function () {
    $code = app(IssuePairingCode::class)->handle($this->club, now());

    expect($code)->toMatch('/^[2-9A-HJKMNP-Z]{4}-[2-9A-HJKMNP-Z]{4}$/');

    $res = pair(['code' => strtolower(str_replace('-', '', $code))])->assertCreated()->json();

    expect($res['token'])->toHaveLength(64)
        ->and($res['club'])->toMatchArray(['id' => $this->club->id, 'slug' => 'six-pocket'])
        ->and($this->club->fresh()->hub->token_hash)->toBe(hash('sha256', $res['token']))
        ->and($this->club->fresh()->hub->name)->toBe('Counter PC')
        ->and($this->club->fresh()->hasHub())->toBeTrue();
});

it('refuses a wrong, expired or used code', function () {
    $code = app(IssuePairingCode::class)->handle($this->club, now());

    pair(['code' => 'ABCD-EFGH'])->assertStatus(422)
        ->assertJson(['error' => 'refused', 'message' => 'That pairing code is wrong or has expired.']);

    Carbon::setTestNow(now()->addMinutes(16));
    pair(['code' => $code])->assertStatus(422)->assertJson(['message' => 'That pairing code is wrong or has expired.']);

    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $fresh = app(IssuePairingCode::class)->handle($this->club, now());
    pair(['code' => $fresh])->assertCreated();
    pair(['code' => $fresh])->assertStatus(422)->assertJson(['message' => 'That pairing code is wrong or has expired.']);
});

it('refuses while the website counter has a running table or an open bill', function () {
    $session = walkInAt(station('Pool 1'), '2026-12-10 14:30');
    $code = app(IssuePairingCode::class)->handle($this->club, now());

    pair(['code' => $code])->assertStatus(422)
        ->assertJson(['message' => 'Close all running tables and bills on the website counter first.']);

    $session->update(['ended_at' => now()]);
    $session->bill->update(['status' => 'paid']);
    app(OpenCafeBill::class)->handle($this->club, User::factory()->staff($this->club)->create());

    pair(['code' => $code])->assertStatus(422)
        ->assertJson(['message' => 'Close all running tables and bills on the website counter first.']);
});

it('cuts the old PC off when a new one pairs', function () {
    $first = app(PairHub::class)->handle(app(IssuePairingCode::class)->handle($this->club, now()), 'Old PC', '1.0.0', now());
    $this->withToken($first['token'])->getJson('/api/hub/ping')->assertNoContent();

    Carbon::setTestNow(now()->addHour());
    $second = app(PairHub::class)->handle(app(IssuePairingCode::class)->handle($this->club, now()), 'New PC', '1.0.0', now());

    $this->withToken($first['token'])->getJson('/api/hub/ping')->assertUnauthorized()->assertJson(['error' => 'replaced']);
    $this->withToken($second['token'])->getJson('/api/hub/ping')->assertNoContent();
    $this->withToken('not-a-token')->getJson('/api/hub/ping')->assertUnauthorized()->assertJson(['error' => 'unauthorized']);
    expect($this->club->fresh()->hub->name)->toBe('New PC')
        ->and(Hub::whereNotNull('revoked_at')->count())->toBe(1);
});

it('warns before replacing or removing a PC that still has changes to send', function () {
    $paired = app(PairHub::class)->handle(app(IssuePairingCode::class)->handle($this->club, now()), 'Old PC', '1.0.0', now());
    $paired['hub']->update(['pending' => 3, 'last_seen_at' => now()->subHour()]);

    expect(fn () => app(IssuePairingCode::class)->handle($this->club, now()))
        ->toThrow(HubException::class, 'The old PC still has 3 changes to send. Pairing now loses them.')
        ->and(fn () => app(UnpairHub::class)->handle($this->club, now()))
        ->toThrow(HubException::class, 'The old PC still has 3 changes to send. Disconnecting now loses them.')
        ->and(app(IssuePairingCode::class)->handle($this->club, now(), force: true))->toBeString();

    // nothing waiting, but in contact within the last 10 minutes: it may still be working
    $paired['hub']->update(['pending' => 0, 'last_seen_at' => now()->subMinutes(5)]);
    expect(fn () => app(IssuePairingCode::class)->handle($this->club, now()))
        ->toThrow(HubException::class, 'The old PC was in touch in the last 10 minutes and may still be working. Pairing now cuts it off.');

    app(UnpairHub::class)->handle($this->club, now(), force: true);
    expect($this->club->fresh()->hasHub())->toBeFalse();
});

it('gives and checks codes from the commands', function () {
    $this->artisan('sixpocket:hub-pair', ['club' => 'six-pocket'])
        ->expectsOutputToContain('Pairing code:')
        ->assertSuccessful();

    $this->artisan('sixpocket:hub-status', ['club' => 'six-pocket'])
        ->expectsOutputToContain('No PC is paired')
        ->assertSuccessful();

    app(PairHub::class)->handle(app(IssuePairingCode::class)->handle($this->club, now()), 'Counter PC', '1.0.3', now());
    $this->artisan('sixpocket:hub-status', ['club' => 'six-pocket'])
        ->expectsOutputToContain('Counter PC')
        ->expectsOutputToContain('1.0.3')
        ->assertSuccessful();

    $this->artisan('sixpocket:hub-unpair', ['club' => 'six-pocket', '--force' => true])->assertSuccessful();
    expect($this->club->fresh()->hasHub())->toBeFalse();
});

it('has no hub API in hub mode', function () {
    config(['sixpocket.mode' => 'hub']);

    $this->postJson('/api/hub/pair', ['code' => 'X', 'name' => 'PC', 'app_version' => '1.0.0'])->assertNotFound();
});

it('limits each PC, not all of them together, to 120 requests a minute', function () {
    $first = app(PairHub::class)->handle(app(IssuePairingCode::class)->handle($this->club, now()), 'PC', '1.0.0', now());

    foreach (range(1, 120) as $i) {
        $this->withToken($first['token'])->getJson('/api/hub/ping')->assertNoContent();
    }
    $this->withToken($first['token'])->getJson('/api/hub/ping')->assertTooManyRequests();

    $other = Club::factory()->create();
    $second = app(PairHub::class)->handle(app(IssuePairingCode::class)->handle($other, now()), 'PC 2', '1.0.0', now());
    $this->withToken($second['token'])->getJson('/api/hub/ping')->assertNoContent();
});
