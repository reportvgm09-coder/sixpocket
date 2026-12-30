<?php

use App\Counter\BlockStation;
use App\Counter\CounterException;
use App\Counter\MoveSession;
use App\Counter\SetExpectedEnd;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Counter\SwitchPlayers;
use App\Counter\UnblockStation;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\BillLine;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    Carbon::setTestNow(Carbon::parse('2026-12-10 19:00', 'Asia/Kolkata'));
});

function start(string $station, ?PlayerMode $mode = null): PlaySession
{
    return app(StartSession::class)->handle(station($station), test()->staff, mode: $mode);
}

it('charges a 72 minute snooker session and frees the table', function () {
    $session = start('Snooker 1');
    expect(station('Snooker 1')->isFree())->toBeFalse();

    $this->travel(72)->minutes();
    $bill = app(StopSession::class)->handle($session, $this->staff);

    expect($bill->lines->map->only('type', 'description', 'minutes', 'total_paise')->all())->toBe([
        ['type' => 'time', 'description' => 'Snooker 1 · 72 min', 'minutes' => 72, 'total_paise' => 43200],
    ])->and(station('Snooker 1')->isFree())->toBeTrue()
        ->and($session->fresh()->ended_by)->toBe($this->staff->id);
});

it('refuses to start a table that is already playing', function () {
    start('Snooker 1');

    expect(fn () => start('Snooker 1'))->toThrow(CounterException::class, 'Snooker 1 is already playing.')
        ->and(PlaySession::where('station_id', station('Snooker 1')->id)->count())->toBe(1);
});

it('refuses a second stop and adds no second set of lines', function () {
    $session = start('Pool 1');
    $this->travel(40)->minutes();
    app(StopSession::class)->handle($session, $this->staff);

    expect(fn () => app(StopSession::class)->handle($session, $this->staff))
        ->toThrow(CounterException::class, 'This session has already been stopped.')
        ->and(BillLine::count())->toBe(1);
});

it('charges each part of a PS5 session at its own rate', function () {
    $session = start('PS5 1');
    $this->travel(10)->minutes();
    app(SwitchPlayers::class)->handle($session, PlayerMode::Double, $this->staff);
    $this->travel(10)->minutes();

    $bill = app(StopSession::class)->handle($session, $this->staff);

    expect($bill->lines->map->only('description', 'total_paise')->all())->toBe([
        ['description' => 'PS5 1 · 1 player · 10 min', 'total_paise' => 3300],
        ['description' => 'PS5 1 · 2 players · 20 min', 'total_paise' => 8300],
    ]);
});

it('refuses to switch players on a table', function () {
    $session = start('Snooker 2');

    expect(fn () => app(SwitchPlayers::class)->handle($session, PlayerMode::Double, $this->staff))
        ->toThrow(CounterException::class, 'Only a PS5 has a 1 or 2 player rate.');
});

it('refuses to switch a PS5 to the mode it is already on', function () {
    $session = start('PS5 2', PlayerMode::Double);

    expect(fn () => app(SwitchPlayers::class)->handle($session, PlayerMode::Double, $this->staff))
        ->toThrow(CounterException::class, 'PS5 2 is already on 2 players.');
});

it('moves a session to a free station and charges the new rate after the move', function () {
    $session = start('Pool 1');
    $this->travel(20)->minutes();
    app(MoveSession::class)->handle($session, station('Snooker 2'), $this->staff);
    $this->travel(20)->minutes();

    $bill = app(StopSession::class)->handle($session->fresh(), $this->staff);

    expect($bill->lines->map->only('description', 'total_paise')->all())->toBe([
        ['description' => 'Pool 1 · 20 min', 'total_paise' => 6000],
        ['description' => 'Snooker 2 · 20 min', 'total_paise' => 12000],
    ])->and(station('Pool 1')->isFree())->toBeTrue()
        ->and(station('Snooker 2')->isFree())->toBeTrue();
});

it('keeps the station free and busy states right after a move', function () {
    $session = start('Pool 1');
    app(MoveSession::class)->handle($session, station('Pool 2'), $this->staff);

    expect(station('Pool 1')->isFree())->toBeTrue()
        ->and(station('Pool 2')->openSession()?->id)->toBe($session->id);
});

it('refuses to move to a station that is in use or blocked', function () {
    $session = start('Pool 1');
    start('Pool 2');
    app(BlockStation::class)->handle(station('Snooker 1'), $this->staff, 'Cloth being brushed', null);

    expect(fn () => app(MoveSession::class)->handle($session, station('Pool 2'), $this->staff))
        ->toThrow(CounterException::class, 'Pool 2 is already playing.')
        ->and(fn () => app(MoveSession::class)->handle($session, station('Snooker 1'), $this->staff))
        ->toThrow(CounterException::class, 'Snooker 1 is blocked: Cloth being brushed.');
});

it('keeps the player mode when a PS5 session moves to the other PS5', function () {
    $session = start('PS5 1', PlayerMode::Double);
    $this->travel(30)->minutes();
    app(MoveSession::class)->handle($session, station('PS5 2'), $this->staff);
    $this->travel(30)->minutes();

    $bill = app(StopSession::class)->handle($session->fresh(), $this->staff);

    expect($bill->lines->pluck('description')->all())->toBe([
        'PS5 1 · 2 players · 30 min', 'PS5 2 · 2 players · 30 min',
    ]);
});

it('does not start a blocked station until it is unblocked', function () {
    app(BlockStation::class)->handle(station('Pool 2'), $this->staff, 'Repair', null);

    expect(fn () => start('Pool 2'))->toThrow(CounterException::class, 'Pool 2 is blocked: Repair.');

    app(UnblockStation::class)->handle(station('Pool 2'), $this->staff);
    expect(station('Pool 2')->isFree())->toBeTrue()
        ->and(start('Pool 2')->station_id)->toBe(station('Pool 2')->id);
});

it('stops blocking once the block runs out', function () {
    app(BlockStation::class)->handle(station('Pool 2'), $this->staff, 'Repair', now()->addHour());
    expect(station('Pool 2')->isFree())->toBeFalse();

    $this->travel(61)->minutes();
    expect(station('Pool 2')->isFree())->toBeTrue()
        ->and(station('Pool 2')->activeBlock())->toBeNull();
});

it('refuses to block a station that is in use', function () {
    start('Snooker 1');

    expect(fn () => app(BlockStation::class)->handle(station('Snooker 1'), $this->staff, 'Repair', null))
        ->toThrow(CounterException::class, 'Snooker 1 is already playing.');
});

it('refuses a block that ends in the past', function () {
    expect(fn () => app(BlockStation::class)->handle(station('Pool 1'), $this->staff, 'Repair', now()->subMinute()))
        ->toThrow(CounterException::class, 'Pick a time later than now.');
});

it('refuses to start a station that is switched off', function () {
    station('PS5 2')->update(['active' => false]);

    expect(fn () => start('PS5 2'))->toThrow(CounterException::class, 'PS5 2 is switched off.');
});

it('saves and clears the expected end time', function () {
    $session = start('Snooker 1');

    app(SetExpectedEnd::class)->handle($session, now()->addMinutes(90), $this->staff);
    expect($session->fresh()->expected_end_at->equalTo(now()->addMinutes(90)))->toBeTrue();

    app(SetExpectedEnd::class)->handle($session, null, $this->staff);
    expect($session->fresh()->expected_end_at)->toBeNull();

    expect(fn () => app(SetExpectedEnd::class)->handle($session, now()->subMinute(), $this->staff))
        ->toThrow(CounterException::class, 'Pick a time later than now.');
});

it('logs who did each action', function () {
    $session = start('PS5 1');
    app(SwitchPlayers::class)->handle($session, PlayerMode::Double, $this->staff);
    app(SetExpectedEnd::class)->handle($session, now()->addHour(), $this->staff);
    app(MoveSession::class)->handle($session, station('PS5 2'), $this->staff);
    app(StopSession::class)->handle($session->fresh(), $this->staff);
    app(BlockStation::class)->handle(station('Pool 1'), $this->staff, 'Repair', null);
    app(UnblockStation::class)->handle(station('Pool 1'), $this->staff);

    expect(Activity::pluck('action')->all())->toBe([
        'session.started', 'session.players_switched', 'session.expected_end_set',
        'session.moved', 'session.stopped', 'station.blocked', 'station.unblocked',
    ])->and(Activity::distinct()->pluck('user_id')->all())->toBe([$this->staff->id]);
});

it('leaves out a part that lasted no minutes', function () {
    $session = start('PS5 1');
    $this->travel(40)->minutes();
    app(SwitchPlayers::class)->handle($session, PlayerMode::Double, $this->staff);
    $this->travel(20)->seconds();

    $bill = app(StopSession::class)->handle($session, $this->staff);

    expect($bill->lines->map->only('description', 'total_paise')->all())->toBe([
        ['description' => 'PS5 1 · 1 player · 40 min', 'total_paise' => 13300],
    ]);
});

it('starts with a customer name and an expected end', function () {
    $session = app(StartSession::class)->handle(station('Pool 1'), $this->staff, '  Rahul ', now()->addHour());

    expect($session->customer_name)->toBe('Rahul')
        ->and($session->bill->customer_name)->toBe('Rahul')
        ->and($session->expected_end_at->equalTo(now()->addHour()))->toBeTrue();
});
