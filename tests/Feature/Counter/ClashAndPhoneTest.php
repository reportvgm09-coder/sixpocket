<?php

use App\Counter\BookingClash;
use App\Counter\CounterException;
use App\Counter\MoveBooking;
use App\Counter\StartSession;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    Carbon::setTestNow(Carbon::parse('2026-12-10 19:00', 'Asia/Kolkata'));
});

function clashOf(Closure $start): ?BookingClash
{
    try {
        $start();
    } catch (BookingClash $clash) {
        return $clash;
    }

    return null;
}

it('warns before an open-ended walk-in runs into a booking, naming a free table to move it to', function () {
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 19:40');

    $clash = clashOf(fn () => app(StartSession::class)->handle(station('Snooker 1'), $this->staff));

    expect($clash)->not->toBeNull()
        ->and($clash->getMessage())->toBe('Amit has booked Snooker 1 at 7:40 PM.')
        ->and($clash->booking->id)->toBe($booking->id)
        ->and($clash->alternative?->name)->toBe('Snooker 2')
        ->and(PlaySession::count())->toBe(0);
});

it('offers no table to move to when the other one is busy too', function () {
    app(StartSession::class)->handle(station('Snooker 2'), $this->staff);
    bookingAt(station('Snooker 1'), '2026-12-10 19:40');

    expect(clashOf(fn () => app(StartSession::class)->handle(station('Snooker 1'), $this->staff))->alternative)->toBeNull();
});

it('starts without a warning when the walk-in ends by the booking, or the booking is past the walk-in hold', function () {
    bookingAt(station('Snooker 1'), '2026-12-10 19:40');
    bookingAt(station('Pool 1'), '2026-12-10 20:00');

    app(StartSession::class)->handle(station('Snooker 1'), $this->staff, expectedEnd: ist('2026-12-10 19:40'));
    app(StartSession::class)->handle(station('Pool 1'), $this->staff);

    expect(PlaySession::count())->toBe(2);
});

it('starts anyway when staff say so', function () {
    bookingAt(station('Snooker 1'), '2026-12-10 19:40');

    app(StartSession::class)->handle(station('Snooker 1'), $this->staff, allowClash: true);

    expect(PlaySession::count())->toBe(1);
});

it('moves a booking to a free table of the same game and logs it', function () {
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 19:40');

    app(MoveBooking::class)->handle($booking, station('Snooker 2'), $this->staff, now());

    expect($booking->fresh()->station->name)->toBe('Snooker 2');
    $this->assertDatabaseHas('activity_log', ['action' => 'booking.moved', 'subject_id' => $booking->id]);
});

it('refuses to move a booking onto a busy table, another game, or after check-in', function () {
    app(StartSession::class)->handle(station('Snooker 2'), $this->staff);
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 19:40');
    $arrived = bookingAt(station('Pool 1'), '2026-12-10 18:40', 60, 'checked_in');

    expect(fn () => app(MoveBooking::class)->handle($booking, station('Snooker 2'), $this->staff, now()))
        ->toThrow(CounterException::class, "Snooker 2 isn't free 7:40–8:40 PM.");
    expect(fn () => app(MoveBooking::class)->handle($booking, station('Pool 1'), $this->staff, now()))
        ->toThrow(CounterException::class, 'A snooker booking can only move to another snooker table.');
    expect(fn () => app(MoveBooking::class)->handle($arrived, station('Pool 2'), $this->staff, now()))
        ->toThrow(CounterException::class, 'Only a booking that is still waiting can be moved.');
    expect($booking->fresh()->station->name)->toBe('Snooker 1');
});
