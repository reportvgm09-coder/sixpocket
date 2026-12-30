<?php

use App\Booking\Availability;
use App\Booking\CancelBooking;
use App\Counter\CheckInBooking;
use App\Counter\CounterException;
use App\Counter\MarkNoShow;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Booking;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    Carbon::setTestNow(Carbon::parse('2026-12-10 19:00', 'Asia/Kolkata'));
});

it('checks a booking in: the timer starts at the booked rate, named after the customer', function () {
    $booking = bookingAt(station('PS5 1'), '2026-12-10 19:15', 120);
    $booking->update(['mode' => PlayerMode::Double]);

    $session = app(CheckInBooking::class)->handle($booking, $this->staff, now());

    $booking->refresh();
    expect($session->station->name)->toBe('PS5 1')
        ->and($session->customer_name)->toBe('Amit')
        ->and($session->bill->customer_name)->toBe('Amit')
        ->and($session->booking_id)->toBe($booking->id)
        ->and($session->started_at->toIso8601String())->toBe('2026-12-10T19:00:00+05:30')
        ->and($session->expected_end_at->toIso8601String())->toBe('2026-12-10T21:00:00+05:30')
        ->and($session->segments->sole()->mode)->toBe(PlayerMode::Double)
        ->and($session->segments->sole()->rate_paise_per_hour)->toBe(25000)
        ->and($booking->status)->toBe(Booking::CHECKED_IN)
        ->and($booking->checked_in_at->toIso8601String())->toBe('2026-12-10T19:00:00+05:30')
        ->and($booking->play_session_id)->toBe($session->id);
});

it('refuses to check in on a station that is still in use', function () {
    app(StartSession::class)->handle(station('Snooker 1'), $this->staff);
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 19:15');

    expect(fn () => app(CheckInBooking::class)->handle($booking, $this->staff, now()))
        ->toThrow(CounterException::class, 'Snooker 1 is already playing.');
    expect($booking->fresh()->status)->toBe(Booking::BOOKED)
        ->and(PlaySession::count())->toBe(1);
});

it('asks before checking in a no-show, then checks them in', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-10 18:30', 60, Booking::NO_SHOW);

    expect(fn () => app(CheckInBooking::class)->handle($booking, $this->staff, now()))
        ->toThrow(CounterException::class, 'Mark this no-show as arrived?');

    app(CheckInBooking::class)->handle($booking, $this->staff, now(), confirmNoShow: true);

    expect($booking->fresh()->status)->toBe(Booking::CHECKED_IN);
});

it('refuses to check in a cancelled booking or one already checked in', function () {
    $cancelled = bookingAt(station('Pool 1'), '2026-12-10 19:15', 60, Booking::CANCELLED);
    $done = bookingAt(station('Pool 2'), '2026-12-10 19:15', 60, Booking::CHECKED_IN);

    expect(fn () => app(CheckInBooking::class)->handle($cancelled, $this->staff, now()))
        ->toThrow(CounterException::class, 'This booking was cancelled.');
    expect(fn () => app(CheckInBooking::class)->handle($done, $this->staff, now()))
        ->toThrow(CounterException::class, 'This booking is already checked in.');
});

it('charges at least the booked time when a booking leaves early', function () {
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 19:00', 120);
    $session = app(CheckInBooking::class)->handle($booking, $this->staff, now());
    $this->travel(80)->minutes();

    $bill = app(StopSession::class)->handle($session, $this->staff);

    expect($bill->lines->sole()->minutes)->toBe(120)
        ->and($bill->lines->sole()->total_paise)->toBe(72000)
        ->and($booking->fresh()->status)->toBe(Booking::COMPLETED);
});

it('charges the minutes played when a booking stays past its booked time', function () {
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 19:00', 60);
    $session = app(CheckInBooking::class)->handle($booking, $this->staff, now());
    $this->travel(75)->minutes();

    expect(app(StopSession::class)->handle($session, $this->staff)->lines->sole()->minutes)->toBe(75);
});

it('marks a no-show early once the start time has passed', function () {
    $booking = bookingAt(station('Pool 2'), '2026-12-10 18:55');

    app(MarkNoShow::class)->handle($booking, $this->staff);

    expect($booking->fresh()->status)->toBe(Booking::NO_SHOW);
    $this->assertDatabaseHas('activity_log', ['action' => 'booking.no_show', 'user_id' => $this->staff->id]);
});

it('will not mark a no-show before the start time or after check-in', function () {
    $later = bookingAt(station('Pool 2'), '2026-12-10 19:30');
    $arrived = bookingAt(station('Pool 1'), '2026-12-10 18:55', 60, Booking::CHECKED_IN);

    expect(fn () => app(MarkNoShow::class)->handle($later, $this->staff))
        ->toThrow(CounterException::class, "It isn't 7:30 PM yet. If they aren't coming, cancel the booking instead.");
    expect(fn () => app(MarkNoShow::class)->handle($arrived, $this->staff))
        ->toThrow(CounterException::class, 'Only a booking that is still waiting can be marked as a no-show.');
    expect($later->fresh()->status)->toBe(Booking::BOOKED);
});

it('frees the slot for online booking once staff cancel with a reason', function () {
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 20:00', 60);
    $times = fn () => collect(Availability::startTimes($this->club, Game::Snooker, station('Snooker 2'), Carbon::parse('2026-12-10'), now()))
        ->pluck('at')->map(fn ($t) => $t->format('H:i'))->all();
    expect($times())->not->toContain('20:00');

    app(CancelBooking::class)->handle($booking, now(), $this->staff, 'Customer called to cancel');

    expect($times())->toContain('20:00');
});

it('refuses to check in a booking for another day', function () {
    $tomorrow = bookingAt(station('Pool 1'), '2026-12-11 19:00');
    $lastNight = bookingAt(station('Pool 2'), '2026-12-10 00:30', 60, 'no_show');

    expect(fn () => app(CheckInBooking::class)->handle($tomorrow, $this->staff, now()))
        ->toThrow(CounterException::class, 'This booking is for Fri 11 Dec at 7:00 PM. Check it in on the day.');
    expect(fn () => app(CheckInBooking::class)->handle($lastNight, $this->staff, now(), confirmNoShow: true))
        ->toThrow(CounterException::class, 'This booking is for Thu 10 Dec at 12:30 AM. Check it in on the day.');
    expect(PlaySession::count())->toBe(0);
});

it('checks in after midnight a booking that belongs to the night in progress', function () {
    $this->travelTo(ist('2026-12-11 00:20'));
    $booking = bookingAt(station('Pool 1'), '2026-12-11 00:30');

    app(CheckInBooking::class)->handle($booking, $this->staff, now());

    expect($booking->fresh()->status)->toBe(Booking::CHECKED_IN);
});
