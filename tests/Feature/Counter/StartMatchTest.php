<?php

use App\Counter\BookingClash;
use App\Counter\CounterException;
use App\Counter\MatchStart;
use App\Counter\StartMatch;
use App\Counter\StopSession;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 20:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->arjun = member('9800000011', 'Arjun');
    $this->rohan = member('9800000012', 'Rohan');
});

function startMatch(string $station, array $with = [], string $from = 'counter'): PlaySession
{
    return app(StartMatch::class)->handle(station($station), test()->staff, new MatchStart(...$with), $from);
}

function booked(string $station = 'Pool 2', string $at = '2026-12-10 20:00', int $minutes = 90): Booking
{
    $booking = bookingAt(station($station), $at, $minutes);
    $booking->update(['code' => 'SP-AB23']);

    return $booking;
}

it('starts a booked table with its code', function () {
    $booking = booked();
    $session = startMatch('Pool 2', ['match' => 'non_members', 'bookingId' => $booking->id, 'code' => 'ab23']);

    expect($session->match_kind)->toBe('non_members')->and($session->booking_id)->toBe($booking->id)
        ->and($session->expected_end_at->equalTo(ist('2026-12-10 21:30')))->toBeTrue()
        ->and($session->bill->customer_name)->toBe('Amit')->and($session->bill->customer->phone)->toBe('+919800000001')
        ->and($booking->fresh()->status)->toBe(Booking::CHECKED_IN)
        ->and(Activity::where('action', 'booking.code_skipped')->exists())->toBeFalse();
});

it('asks for the code', function () {
    $booking = booked();

    expect(fn () => startMatch('Pool 2', ['match' => 'non_members', 'bookingId' => $booking->id]))->toThrow(CounterException::class, 'Enter the booking code, or skip it.')
        ->and(fn () => startMatch('Pool 2', ['match' => 'non_members', 'bookingId' => $booking->id, 'code' => 'ZZ99']))->toThrow(CounterException::class, 'That code isn’t right.')
        ->and(fn () => startMatch('Pool 2', ['match' => 'non_members']))->toThrow(BookingClash::class)
        ->and(PlaySession::count())->toBe(0);
});

it('writes down who skipped the code, and where', function () {
    $booking = booked();
    startMatch('Pool 2', ['match' => 'non_members', 'bookingId' => $booking->id, 'codeSkipped' => true], 'website');

    $log = Activity::where('action', 'booking.code_skipped')->sole();
    expect($log->user_id)->toBe($this->staff->id)->and($log->subject_id)->toBe($booking->id)
        ->and($log->data)->toMatchArray(['station' => 'Pool 2', 'from' => 'website']);
});

it('refuses a booking of another table', function () {
    $booking = booked('Snooker 1');

    expect(fn () => startMatch('Pool 2', ['match' => 'non_members', 'bookingId' => $booking->id, 'codeSkipped' => true]))
        ->toThrow(CounterException::class, 'That booking is for Snooker 1.');
});

it('starts someone early with their code on a free table', function () {
    $booking = booked('Pool 2', '2026-12-10 22:00');
    $session = startMatch('Pool 2', ['match' => 'non_members', 'code' => 'AB23']);

    expect($session->booking_id)->toBe($booking->id)
        ->and($session->expected_end_at->equalTo(ist('2026-12-10 21:30')))->toBeTrue();
});

it('takes a no-show who comes late with the code, or when staff say so', function () {
    $booking = booked();
    $booking->update(['status' => Booking::NO_SHOW]);

    expect(fn () => startMatch('Pool 2', ['match' => 'non_members', 'bookingId' => $booking->id, 'codeSkipped' => true]))->toThrow(CounterException::class);
    startMatch('Pool 2', ['match' => 'non_members', 'bookingId' => $booking->id, 'codeSkipped' => true, 'lateArrival' => true]);
    expect($booking->fresh()->status)->toBe(Booking::CHECKED_IN);
});

it('starts a members match with its players', function () {
    $session = startMatch('Pool 1', ['match' => 'members', 'players' => [$this->arjun->id, $this->rohan->id], 'minutes' => 120]);

    expect($session->playersLabel())->toBe('Arjun v Rohan')
        ->and($session->expected_end_at->equalTo(ist('2026-12-10 22:00')))->toBeTrue()
        ->and($session->bill->customer_id)->toBeNull();
});

it('starts nothing when the players are wrong or the kind is missing', function (array $with, string $why) {
    expect(fn () => startMatch('Pool 1', $with))->toThrow(CounterException::class, $why)
        ->and(PlaySession::count())->toBe(0);
})->with([
    [['match' => 'members'], 'Pick 2 players'],
    [['match' => 'members', 'players' => [null, null]], 'must be a member'],
    [['match' => 'friends'], 'Choose the kind of match.'],
]);

it('prices a PS5 by its players', function () {
    $two = startMatch('PS5 1', ['match' => 'members', 'players' => [$this->arjun->id, null]]);
    $one = startMatch('PS5 2', ['match' => 'non_members', 'mode' => PlayerMode::Single]);

    expect($two->segments()->sole()->mode)->toBe(PlayerMode::Double)->and($one->segments()->sole()->mode)->toBe(PlayerMode::Single);
});

it('changes the price of a PS5 booked for one when two play', function () {
    $booking = booked('PS5 1');
    $booking->update(['mode' => PlayerMode::Single]);
    $session = startMatch('PS5 1', ['match' => 'members', 'code' => 'AB23', 'players' => [$this->arjun->id, null]]);

    expect($session->segments()->sole()->mode)->toBe(PlayerMode::Double);
});

it('warns before running into a booking, unless told to start', function () {
    booked('Pool 2', '2026-12-10 20:40');

    expect(fn () => startMatch('Pool 2', ['match' => 'non_members']))->toThrow(BookingClash::class)
        ->and(startMatch('Pool 2', ['match' => 'non_members', 'until' => ist('2026-12-10 20:40')])->isRunning())->toBeTrue();
});

it('starts the clock when the button was pressed, never before the last game ended or later than now', function () {
    $first = startMatch('Pool 1', ['match' => 'non_members', 'at' => ist('2026-12-10 19:59:50')]);
    expect($first->started_at->equalTo(ist('2026-12-10 19:59:50')))->toBeTrue();

    Carbon::setTestNow(ist('2026-12-10 21:00'));
    app(StopSession::class)->handle($first, $this->staff);
    Carbon::setTestNow(ist('2026-12-10 21:00:05'));
    $second = startMatch('Pool 1', ['match' => 'non_members', 'at' => ist('2026-12-10 20:59:50')]);
    expect($second->started_at->equalTo(ist('2026-12-10 21:00')))->toBeTrue();

    expect(startMatch('Snooker 1', ['match' => 'non_members', 'at' => ist('2026-12-10 23:00')])->started_at->equalTo(now()))->toBeTrue();
});

it('starts a table once', function () {
    startMatch('Pool 1', ['match' => 'non_members']);

    expect(fn () => startMatch('Pool 1', ['match' => 'non_members']))->toThrow(CounterException::class, 'Pool 1 is already playing.')
        ->and(PlaySession::count())->toBe(1);
});
