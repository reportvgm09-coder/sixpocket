<?php

use App\Booking\Availability;
use App\Counter\StopSession;
use App\Enums\Game;
use App\Models\SpecialDay;
use App\Models\StationBlock;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub(); // open 11 AM to 1 AM every day
    Carbon::setTestNow(ist('2026-12-10 19:42'));
});

/**
 * Start times for a station today (Thu 10 Dec), as "H:i" => max minutes.
 */
function timesFor(?string $station, string $date = '2026-12-10', Game $game = Game::Snooker): array
{
    $slots = Availability::startTimes(test()->club, $game, $station ? station($station) : null, ist($date), now());

    return collect($slots)->mapWithKeys(fn ($s) => [$s['at']->format('H:i') => $s['max_minutes']])->all();
}

it('offers only times after now, every 30 minutes, until an hour before closing', function () {
    $slots = Availability::startTimes($this->club, Game::Snooker, station('Snooker 2'), ist('2026-12-10'), now());

    expect($slots[0]['at']->format('Y-m-d H:i'))->toBe('2026-12-10 20:00')
        ->and($slots[0]['max_minutes'])->toBe(180)
        ->and($slots[0]['after_midnight'])->toBeFalse()
        ->and(end($slots)['at']->format('Y-m-d H:i'))->toBe('2026-12-11 00:00')
        ->and(end($slots)['max_minutes'])->toBe(60)
        ->and(end($slots)['after_midnight'])->toBeTrue()
        ->and(count($slots))->toBe(9); // 20:00 to 00:00
});

it('hides times a booking takes and limits durations before the next one', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 21:00', 60);

    $times = timesFor('Snooker 2');

    expect($times)->toHaveKey('20:00')
        ->and($times['20:00'])->toBe(60)
        ->and($times)->not->toHaveKey('20:30') // only 30 free minutes before 21:00
        ->and($times)->not->toHaveKey('21:00')
        ->and($times)->not->toHaveKey('21:30')
        ->and($times['22:00'])->toBe(180);
});

it('stops blocking a booking nobody checked in after the grace period', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 19:20', 60);

    Carbon::setTestNow(ist('2026-12-10 19:34'));
    expect(array_key_first(timesFor('Snooker 2')))->toBe('20:30');

    Carbon::setTestNow(ist('2026-12-10 19:36'));
    expect(array_key_first(timesFor('Snooker 2')))->toBe('20:00')
        ->and(timesFor('Snooker 2')['20:00'])->toBe(180);
});

it('ignores cancelled, checked-in and no-show bookings', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 20:00', 60, 'cancelled');
    bookingAt(station('Snooker 2'), '2026-12-10 21:00', 60, 'no_show');
    bookingAt(station('Snooker 2'), '2026-12-10 22:00', 60, 'checked_in');

    expect(timesFor('Snooker 2')['20:00'])->toBe(180);
});

it('holds an open-ended walk-in for the next hour', function () {
    walkInAt(station('Snooker 2'), '2026-12-10 19:00');

    expect(array_key_first(timesFor('Snooker 2')))->toBe('21:00'); // busy till 20:42
});

it('holds a walk-in until its expected end, then rolls an hour on', function () {
    walkInAt(station('Snooker 2'), '2026-12-10 19:00', '2026-12-10 20:30');
    expect(array_key_first(timesFor('Snooker 2')))->toBe('20:30');

    Carbon::setTestNow(ist('2026-12-10 20:45'));
    expect(array_key_first(timesFor('Snooker 2')))->toBe('22:00'); // busy till 21:45
});

it('treats blocks and switched-off stations as busy', function () {
    $owner = User::factory()->owner($this->club)->create();
    StationBlock::create(['station_id' => station('Snooker 2')->id, 'starts_at' => now(), 'ends_at' => ist('2026-12-10 22:00'), 'reason' => 'Re-clothing', 'user_id' => $owner->id]);
    StationBlock::create(['station_id' => station('Pool 1')->id, 'starts_at' => now(), 'ends_at' => null, 'reason' => 'Broken leg', 'user_id' => $owner->id]);
    station('PS5 1')->update(['active' => false]);

    expect(array_key_first(timesFor('Snooker 2')))->toBe('22:00')
        ->and(timesFor('Pool 1', game: Game::Pool))->toBe([])
        ->and(timesFor('PS5 1', game: Game::Ps5))->toBe([]);
});

it('shows a time for Any when one table of the game is free, and picks the lowest-numbered', function () {
    bookingAt(station('Snooker 1'), '2026-12-10 21:00', 60);
    bookingAt(station('Snooker 2'), '2026-12-10 21:00', 120);

    $any = timesFor(null);

    expect($any)->not->toHaveKey('21:00')
        ->and($any['20:00'])->toBe(60)
        ->and($any['22:00'])->toBe(180) // Snooker 1 is free from 22:00
        ->and(Availability::freeStation($this->club, Game::Snooker, null, ist('2026-12-10 20:00'), ist('2026-12-10 21:00'), now())->name)->toBe('Snooker 1')
        ->and(Availability::freeStation($this->club, Game::Snooker, null, ist('2026-12-10 22:00'), ist('2026-12-10 23:00'), now())->name)->toBe('Snooker 1')
        ->and(Availability::freeStation($this->club, Game::Snooker, null, ist('2026-12-10 21:00'), ist('2026-12-10 22:00'), now()))->toBeNull();
});

it('keeps a station choice inside opening hours', function () {
    expect(Availability::freeStation($this->club, Game::Snooker, station('Snooker 1'), ist('2026-12-11 00:30'), ist('2026-12-11 01:30'), now()))->toBeNull()
        ->and(Availability::freeStation($this->club, Game::Snooker, station('Snooker 1'), ist('2026-12-11 00:00'), ist('2026-12-11 01:00'), now())?->name)->toBe('Snooker 1')
        ->and(Availability::freeStation($this->club, Game::Snooker, station('Snooker 1'), ist('2026-12-11 10:00'), ist('2026-12-11 11:00'), now()))->toBeNull();
});

it('ignores the booking being moved when checking a station', function () {
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 21:00', 60);

    expect(Availability::freeStation($this->club, Game::Snooker, station('Snooker 2'), ist('2026-12-10 21:00'), ist('2026-12-10 22:00'), now()))->toBeNull()
        ->and(Availability::freeStation($this->club, Game::Snooker, station('Snooker 2'), ist('2026-12-10 21:00'), ist('2026-12-10 22:00'), now(), $booking->id)?->name)->toBe('Snooker 2');
});

it('frees the station as soon as a session stops', function () {
    $session = walkInAt(station('Snooker 2'), '2026-12-10 19:00');
    app(StopSession::class)->handle($session, User::factory()->staff($this->club)->create());

    expect(array_key_first(timesFor('Snooker 2')))->toBe('20:00');
});

it('offers nothing on a closed special day', function () {
    SpecialDay::create(['club_id' => $this->club->id, 'date' => '2026-12-11', 'closed' => true]);

    expect(timesFor('Snooker 2', '2026-12-11'))->toBe([]);
});

it('lists the durations that fit', function () {
    expect(Availability::durationsFor(150))->toBe([60, 90, 120])
        ->and(Availability::durationsFor(180))->toBe([60, 90, 120, 180])
        ->and(Availability::durationsFor(30))->toBe([]);
});
