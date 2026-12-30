<?php

use App\Counter\AddMenuItem;
use App\Counter\BlockStation;
use App\Counter\CounterBoard;
use App\Counter\OpenCafeBill;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Enums\PlayerMode;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    Carbon::setTestNow(Carbon::parse('2026-12-10 19:00', 'Asia/Kolkata'));
});

function boardStation(string $name): array
{
    return collect(CounterBoard::for(test()->club, now())['stations'])->firstWhere('name', $name);
}

it('lists every station in map order, free to start', function () {
    $board = CounterBoard::for($this->club, now());

    expect(array_column($board['stations'], 'name'))->toBe(['Snooker 1', 'Snooker 2', 'Pool 1', 'Pool 2', 'PS5 1', 'PS5 2'])
        ->and(boardStation('Pool 1'))->toMatchArray(['game' => 'pool', 'state' => 'free'])
        ->and(boardStation('Pool 1'))->not->toHaveKeys(['session', 'block'])
        ->and($board['open_bills'])->toBe([]);
});

it('shows a session with its minutes, its time charge and its café items apart', function () {
    $session = app(StartSession::class)->handle(station('Pool 1'), $this->staff, 'Amit', now()->addHour());
    app(AddMenuItem::class)->handle($session->bill, menuItem($this->club, 'Cold coffee', 90), $this->staff);
    $this->travel(20)->minutes();

    expect(boardStation('Pool 1'))->toMatchArray(['state' => 'in_use'])
        ->and(boardStation('Pool 1')['session'])->toMatchArray([
            'id' => $session->id, 'customer' => 'Amit', 'mode' => null,
            'minutes' => 20, 'time_paise' => 9000, 'cafe_paise' => 9000, 'bill_id' => $session->bill_id,
            'started_at' => '2026-12-10T19:00:00+05:30', 'expected_end_at' => '2026-12-10T20:00:00+05:30',
        ]);
});

it('shows the player count on a PS5', function () {
    app(StartSession::class)->handle(station('PS5 2'), $this->staff, mode: PlayerMode::Double);

    expect(boardStation('PS5 2')['session']['mode'])->toBe('double');
});

it('shows why a station is blocked and until when', function () {
    app(BlockStation::class)->handle(station('Snooker 2'), $this->staff, 'Cloth change', now()->addHours(2));

    expect(boardStation('Snooker 2'))->toMatchArray(['state' => 'blocked', 'block' => ['reason' => 'Cloth change', 'until' => '2026-12-10T21:00:00+05:30']]);
});

it('shows a switched off station as off', function () {
    station('PS5 1')->update(['active' => false]);

    expect(boardStation('PS5 1')['state'])->toBe('off');
});

it('lists open bills with their totals, playing or waiting to pay', function () {
    $stopped = app(StartSession::class)->handle(station('Snooker 1'), $this->staff, 'Rahul');
    $playing = app(StartSession::class)->handle(station('Pool 2'), $this->staff);
    $cafe = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    app(AddMenuItem::class)->handle($cafe, menuItem($this->club, 'Water', 20), $this->staff);
    $this->travel(72)->minutes();
    app(StopSession::class)->handle($stopped, $this->staff);

    expect(CounterBoard::for($this->club, now())['open_bills'])->toBe([
        ['id' => $stopped->bill_id, 'label' => 'Snooker 1 · Rahul', 'total_paise' => 43200, 'running' => false, 'share' => false],
        ['id' => $playing->bill_id, 'label' => 'Pool 2', 'total_paise' => 21600, 'running' => true, 'share' => false],
        ['id' => $cafe->id, 'label' => 'Café bill', 'total_paise' => 2000, 'running' => false, 'share' => false],
    ]);
});

it('shows a station as booked 30 minutes before the start, and not 31', function () {
    $due = bookingAt(station('Snooker 2'), '2026-12-10 19:30', 120);
    bookingAt(station('Pool 1'), '2026-12-10 19:31');

    expect(boardStation('Snooker 2'))->toMatchArray(['state' => 'booked'])
        ->and(boardStation('Snooker 2')['booking'])->toMatchArray([
            'id' => $due->id, 'code' => $due->code, 'customer' => 'Amit', 'phone' => '+91 98000 00001',
            'starts_at' => '2026-12-10T19:30:00+05:30', 'ends_at' => '2026-12-10T21:30:00+05:30',
            'mode' => null, 'source' => 'online', 'no_shows' => 0,
        ])
        ->and(boardStation('Pool 1')['state'])->toBe('free')
        ->and(boardStation('Pool 1')['next'])->toMatchArray(['starts_at' => '2026-12-10T19:31:00+05:30']);
});

it('keeps a booking on the board through its grace period, then lets the station go', function () {
    bookingAt(station('Pool 2'), '2026-12-10 18:50');

    expect(boardStation('Pool 2')['state'])->toBe('booked');

    $this->travel(5)->minutes();
    expect(boardStation('Pool 2')['state'])->toBe('free');
});

it('counts a number’s earlier no-shows on its booking', function () {
    bookingAt(station('Pool 1'), '2026-12-03 19:00', 60, 'no_show');
    bookingAt(station('Pool 1'), '2026-12-05 19:00', 60, 'no_show');
    bookingAt(station('Pool 1'), '2026-12-10 19:15');

    expect(boardStation('Pool 1')['booking']['no_shows'])->toBe(2);
});

it('warns when a booking is due on a station still in use', function () {
    app(StartSession::class)->handle(station('Snooker 1'), $this->staff);
    $soon = bookingAt(station('Snooker 1'), '2026-12-10 19:30');
    app(StartSession::class)->handle(station('Snooker 2'), $this->staff);
    bookingAt(station('Snooker 2'), '2026-12-10 20:00');

    expect(boardStation('Snooker 1'))->toMatchArray(['state' => 'in_use', 'overrun' => true])
        ->and(boardStation('Snooker 1')['next']['id'])->toBe($soon->id)
        ->and(boardStation('Snooker 2'))->toMatchArray(['state' => 'in_use', 'overrun' => false]);
});

it("lists today's bookings by start time with their status, and the newest online booking", function () {
    $late = bookingAt(station('Pool 1'), '2026-12-10 22:00');
    $missed = bookingAt(station('Pool 2'), '2026-12-10 17:00', 60, 'no_show');
    $night = bookingAt(station('PS5 1'), '2026-12-11 00:30');
    $newestOnline = bookingAt(station('Pool 1'), '2026-12-11 19:00');
    $phone = bookingAt(station('Snooker 1'), '2026-12-10 20:00');
    $phone->update(['source' => 'phone']);

    $board = CounterBoard::for($this->club, now());

    expect(array_column($board['bookings'], 'id'))->toBe([$missed->id, $phone->id, $late->id, $night->id])
        ->and($board['bookings'][0])->toMatchArray(['status' => 'no_show', 'station' => 'Pool 2'])
        ->and($board['latest_online_id'])->toBe($newestOnline->id);
});
