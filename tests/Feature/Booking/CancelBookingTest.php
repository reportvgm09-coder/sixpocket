<?php

use App\Booking\Availability;
use App\Booking\BookingException;
use App\Booking\CancelBooking;
use App\Counter\StopSession;
use App\Enums\Game;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    Carbon::setTestNow(ist('2026-12-10 19:42'));
});

function freeAt(string $time): bool
{
    return collect(Availability::startTimes(test()->club, Game::Snooker, station('Snooker 2'), ist('2026-12-10'), now()))
        ->contains(fn ($s) => $s['at']->format('H:i') === $time);
}

it('lets a customer cancel before the start, and frees the slot', function () {
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 21:00');
    expect(freeAt('21:00'))->toBeFalse();

    $cancelled = app(CancelBooking::class)->handle($booking, now());

    expect($cancelled->status)->toBe(Booking::CANCELLED)
        ->and($cancelled->cancelled_at->format('H:i'))->toBe('19:42')
        ->and($cancelled->cancelled_by)->toBeNull()
        ->and(freeAt('21:00'))->toBeTrue()
        ->and(Activity::where('action', 'booking.cancelled')->exists())->toBeTrue();
});

it('refuses a customer cancelling once the booking has started', function () {
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 19:30');

    expect(fn () => app(CancelBooking::class)->handle($booking, now()))
        ->toThrow(BookingException::class, "This booking has started, so it can't be cancelled here. Please call us.");
});

it('lets staff cancel with a reason after the start, and logs it', function () {
    $staff = User::factory()->staff($this->club)->create();
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 19:30');

    $cancelled = app(CancelBooking::class)->handle($booking, now(), $staff, '  Called to cancel  ');

    expect($cancelled->status)->toBe(Booking::CANCELLED)
        ->and($cancelled->cancel_reason)->toBe('Called to cancel')
        ->and($cancelled->cancelled_by)->toBe($staff->id)
        ->and(Activity::where('action', 'booking.cancelled')->first()->data)->toMatchArray(['reason' => 'Called to cancel']);
});

it('refuses cancelling twice, or a booking already checked in', function () {
    $staff = User::factory()->staff($this->club)->create();
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 21:00');
    app(CancelBooking::class)->handle($booking, now());

    expect(fn () => app(CancelBooking::class)->handle($booking, now()))
        ->toThrow(BookingException::class, 'This booking is already cancelled.');

    $arrived = bookingAt(station('Snooker 1'), '2026-12-10 19:30', 60, 'checked_in');
    expect(fn () => app(CancelBooking::class)->handle($arrived, now(), $staff))
        ->toThrow(BookingException::class, "This booking is checked in. Stop the table's session instead.");
});

it('completes the booking when its session stops', function () {
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 19:30', 60, 'checked_in');
    $session = walkInAt(station('Snooker 2'), '2026-12-10 19:30');
    $session->update(['booking_id' => $booking->id]);

    app(StopSession::class)->handle($session, User::factory()->staff($this->club)->create());

    expect($booking->fresh()->status)->toBe(Booking::COMPLETED);
});
