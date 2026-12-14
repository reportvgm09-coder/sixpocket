<?php

use App\Models\SpecialDay;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    Carbon::setTestNow(ist('2026-12-10 19:42'));
});

it('lists the free start times for a table', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 21:00', 60, 'booked');

    $json = $this->getJson('/api/availability?game=snooker&station='.station('Snooker 2')->id.'&date=2026-12-10')
        ->assertOk()->json();

    expect($json['date'])->toBe('2026-12-10')
        ->and($json['durations'])->toBe([60, 90, 120, 180])
        ->and($json['message'])->toBeNull()
        ->and($json['times'][0])->toBe(['at' => '2026-12-10 20:00', 'label' => '8:00 PM', 'after_midnight' => false, 'max_minutes' => 60])
        ->and(collect($json['times'])->pluck('label')->all())->not->toContain('9:00 PM')
        ->and(end($json['times']))->toBe(['at' => '2026-12-11 00:00', 'label' => '12:00 AM', 'after_midnight' => true, 'max_minutes' => 60]);
});

it('answers for any table of a game', function () {
    bookingAt(station('Pool 1'), '2026-12-10 21:00', 60);

    $labels = collect($this->getJson('/api/availability?game=pool&station=any&date=2026-12-10')->json('times'))->pluck('label');

    expect($labels)->toContain('9:00 PM');
});

it('refuses a bad request', function (string $query, string $message) {
    $this->getJson('/api/availability?'.$query)
        ->assertStatus(422)
        ->assertJson(['error' => 'invalid', 'message' => $message]);
})->with([
    'unknown game' => ['game=darts&station=any&date=2026-12-10', 'Pick a game.'],
    'table of another game' => ['game=pool&station=1&date=2026-12-10', 'Pick one of the tables shown.'],
    'bad date' => ['game=snooker&station=any&date=10-12-2026', 'Pick one of the days shown.'],
    'beyond the window' => ['game=snooker&station=any&date=2026-12-13', 'Bookings open 3 days ahead.'],
]);

it('says when the club is closed that day', function () {
    SpecialDay::create(['club_id' => $this->club->id, 'date' => '2026-12-11', 'closed' => true]);

    $this->getJson('/api/availability?game=snooker&station=any&date=2026-12-11')
        ->assertOk()
        ->assertJson(['times' => [], 'message' => "We're closed that day."]);
});

it('never shows who booked', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 21:00');

    $body = $this->getJson('/api/availability?game=snooker&station=any&date=2026-12-10')->getContent();

    expect($body)->not->toContain('Amit')->not->toContain('+91');
});
