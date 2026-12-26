<?php

use App\Counter\StopSession;
use App\Lights\KeepLights;
use App\Models\LightBoard;
use App\Models\LightChannel;
use App\Models\User;
use Illuminate\Support\Carbon;

const TABLES = '192.168.1.50';
const TVS = '192.168.1.51';

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->staff = User::factory()->staff(readyClub())->create();
    $this->boards = fakeBoards();
    lightsOn(['Snooker 1' => 1, 'Snooker 2' => 3, 'Pool 1' => 4, 'Pool 2' => 2]);
    lightsOn(['PS5 1' => 1, 'PS5 2' => 3], TVS, 'TV board');
});

/** Runs the process for the given number of seconds, one tick each. */
function tickFor(int $seconds = 1): void
{
    for ($i = 0; $i < $seconds; $i++) {
        test()->travel(1)->seconds();
        app(KeepLights::class)->tick(now());
    }
}

function channelOf(string $station): LightChannel
{
    return LightChannel::where('station_id', station($station)->id)->firstOrFail();
}

test('a light follows its session, with one command each way', function () {
    tickFor(2);
    expect($this->boards->sent)->toBe([]);

    $session = walkInAt(station('Snooker 1'), '2026-12-10 15:00');
    tickFor(20);
    expect($this->boards->sent)->toBe([[TABLES, 1, true]])->and(channelOf('Snooker 1')->is_on)->toBeTrue();

    app(StopSession::class)->handle($session, $this->staff);
    tickFor(20);
    expect($this->boards->sent)->toBe([[TABLES, 1, true], [TABLES, 1, false]])->and(channelOf('Snooker 1')->is_on)->toBeFalse();
});

test('a healthy board is asked every 10 seconds, not every tick', function () {
    tickFor(20);

    expect(array_count_values($this->boards->called))->toBe([TABLES => 2, TVS => 2]);
});

test('a relay switched some other way is put back', function () {
    walkInAt(station('Snooker 1'), '2026-12-10 15:00');
    tickFor();
    $this->boards->relays[TABLES] = [1 => false, 3 => true];

    tickFor(10);

    expect($this->boards->relays[TABLES][1])->toBeTrue()->and($this->boards->relays[TABLES][3])->toBeFalse();
});

test('a silent board is tried again every 10 seconds and corrected when it returns', function () {
    $this->boards->down = [TABLES];
    walkInAt(station('Snooker 1'), '2026-12-10 15:00');
    tickFor(20);

    $board = LightBoard::where('address', TABLES)->firstOrFail();
    expect(array_count_values($this->boards->called)[TABLES])->toBe(2)
        ->and($board->last_error)->toBe('No answer.')->and($board->last_answered_at)->toBeNull()
        ->and(channelOf('Snooker 1')->is_on)->toBeNull();

    $this->boards->down = [];
    tickFor(10);
    expect($this->boards->relays[TABLES][1])->toBeTrue()->and($board->fresh()->last_error)->toBeNull();
});

test('a board that stops answering keeps the time it last did', function () {
    tickFor();
    $answered = now();
    $this->boards->down = [TABLES];
    tickFor(30);

    expect(LightBoard::where('address', TABLES)->firstOrFail()->last_answered_at->equalTo($answered))->toBeTrue();
});

test('one silent board does not hold up the other', function () {
    $this->boards->down = [TABLES];
    tickFor(2);
    walkInAt(station('PS5 1'), '2026-12-10 15:00');
    $this->boards->called = [];

    tickFor(10);

    expect($this->boards->sent)->toBe([[TVS, 1, true]])->and($this->boards->called[0])->toBe(TVS);
    // the board that answers goes first, even in the tick that tries both
    $this->boards->called = [];
    LightBoard::query()->update(['checked_at' => null]);
    tickFor();
    expect($this->boards->called)->toBe([TVS, TABLES]);
});

test('a light put on by hand before a game goes off when the clock stops', function () {
    channelOf('Snooker 1')->update(['hand_until' => now()->addMinutes(15)]);
    tickFor();
    expect($this->boards->relays[TABLES][1])->toBeTrue();

    $session = walkInAt(station('Snooker 1'), '2026-12-10 15:00');
    tickFor();
    app(StopSession::class)->handle($session, $this->staff);
    tickFor();

    expect($this->boards->relays[TABLES][1])->toBeFalse()->and(channelOf('Snooker 1')->hand_until)->toBeNull();
});

test('a restarted process sends nothing when all is right', function () {
    walkInAt(station('Snooker 1'), '2026-12-10 15:00');
    tickFor();
    $this->boards->sent = [];
    app()->forgetInstance(KeepLights::class);

    tickFor(15);

    expect($this->boards->sent)->toBe([]);
});

test('a relay nobody assigned is left alone', function () {
    $this->boards->relays[TVS] = [2 => true, 4 => true];

    tickFor(30);

    expect($this->boards->sent)->toBe([])->and($this->boards->relays[TVS])->toBe([2 => true, 4 => true]);
});

test('the lights process belongs to the club PC', function () {
    $this->artisan('sixpocket:lights')->assertFailed();
    expect($this->boards->called)->toBe([]);

    pcState();
    $this->artisan('sixpocket:lights')->assertSuccessful();
    expect($this->boards->called)->toBe([TABLES, TVS]);
});
