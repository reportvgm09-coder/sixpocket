<?php

use App\Counter\StartSession;
use App\Enums\PlayerMode;
use App\Models\StationBlock;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    Carbon::setTestNow(ist('2026-12-10 19:42'));
});

function liveStation(array $json, string $name): array
{
    $id = station($name)->id;

    return collect($json['stations'])->firstWhere('id', $id);
}

it('gives each station its state and note, with no names or numbers', function () {
    $staff = User::factory()->staff($this->club)->create();
    walkInAt(station('Snooker 1'), '2026-12-10 19:00', '2026-12-10 20:40');
    bookingAt(station('Snooker 2'), '2026-12-10 20:30');
    StationBlock::create(['station_id' => station('Pool 2')->id, 'starts_at' => now(), 'reason' => 'Re-clothing', 'user_id' => $staff->id]);
    app(StartSession::class)->handle(station('PS5 1'), $staff, 'Vikram', null, PlayerMode::Double);
    station('PS5 2')->update(['active' => false]);

    $response = $this->getJson('/api/live')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $json = $response->json();

    expect($json['open'])->toBe(['open' => true, 'label' => 'Open now'])
        ->and(liveStation($json, 'Snooker 1'))->toMatchArray(['state' => 'in_use', 'note' => 'Free at 8:40 PM'])
        ->and(liveStation($json, 'Snooker 2'))->toMatchArray(['state' => 'soon', 'note' => 'Booked at 8:30 PM'])
        ->and(liveStation($json, 'Pool 1'))->toMatchArray(['state' => 'free', 'note' => 'Free now'])
        ->and(liveStation($json, 'Pool 2'))->toMatchArray(['state' => 'off', 'note' => 'Not available'])
        ->and(liveStation($json, 'PS5 1'))->toMatchArray(['state' => 'in_use', 'note' => 'In use', 'mode' => 'double'])
        ->and(liveStation($json, 'PS5 2'))->toMatchArray(['state' => 'off', 'note' => 'Not available']);

    expect($response->getContent())->not->toContain('Amit')->not->toContain('Vikram')->not->toContain('+91');
});

it('shows a booking as soon within the hour, and not before', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 20:43');
    expect(liveStation($this->getJson('/api/live')->json(), 'Snooker 2')['state'])->toBe('free');

    Carbon::setTestNow(ist('2026-12-10 19:43:10'));
    expect(liveStation($this->getJson('/api/live')->json(), 'Snooker 2')['state'])->toBe('soon');
});

it('keeps a booking as soon through its grace period', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 19:30');

    expect(liveStation($this->getJson('/api/live')->json(), 'Snooker 2')['note'])->toBe('Booked at 7:30 PM');
});

it('says when the club opens while it is closed', function () {
    Carbon::setTestNow(ist('2026-12-10 09:00'));

    $json = $this->getJson('/api/live')->json();

    expect($json['open'])->toBe(['open' => false, 'label' => 'Closed · opens 11 AM'])
        ->and(liveStation($json, 'Pool 1'))->toMatchArray(['state' => 'free', 'note' => 'Closed now']);
});
