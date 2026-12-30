<?php

use App\Counter\StartSession;
use App\Livewire\Counter;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    Carbon::setTestNow(Carbon::parse('2026-12-10 19:00', 'Asia/Kolkata'));
});

/** The map's data, keyed by station name. */
function floorMap(Testable $page): array
{
    preg_match('/data-floor="([^"]*)"/', $page->html(), $m);

    return array_column(json_decode(html_entity_decode($m[1], ENT_QUOTES), true), null, 'name');
}

it('gives the map every table with its place in the room', function () {
    $map = floorMap(Livewire::actingAs($this->staff)->test(Counter::class));

    expect($map)->toHaveCount(6)
        ->and($map['Snooker 1'])->toMatchArray(['game' => 'snooker', 'x' => 85, 'y' => 158, 'w' => 220, 'h' => 120, 'state' => 'free']);
});

it('puts the start time and table amount of a game on the map, and keeps them fresh', function () {
    $page = Livewire::actingAs($this->staff)->test(Counter::class);
    app(StartSession::class)->handle(station('Pool 1'), $this->staff);
    $started = now()->getTimestampMs();
    $this->travel(60)->minutes();

    expect(floorMap($page->call('$refresh'))['Pool 1'])
        ->toMatchArray(['state' => 'in_use', 'started' => $started, 'text' => '₹180']);
});

it('puts the booking time on a table whose customer is due', function () {
    bookingAt(station('Pool 2'), '2026-12-10 19:15');

    expect(floorMap(Livewire::actingAs($this->staff)->test(Counter::class))['Pool 2'])
        ->toMatchArray(['state' => 'booked', 'text' => '7:15 PM']);
});

it('marks a switched-off table on the map', function () {
    Station::whereKey(station('PS5 2')->id)->update(['active' => false]);

    expect(floorMap(Livewire::actingAs($this->staff)->test(Counter::class))['PS5 2']['state'])->toBe('off');
});
