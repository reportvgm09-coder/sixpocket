<?php

use App\Booking\CancelBooking;
use App\Models\Booking;
use App\Models\Message;
use App\Models\User;
use App\WhatsApp\DueMessage;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 12:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
});

/** A booking for 20:00 today, and what its customer was told. */
function toldBooking(string ...$kinds): Booking
{
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 20:00');
    foreach ($kinds as $kind) {
        toldAbout($booking, $kind);
    }

    return $booking;
}

function toldAbout(Booking $booking, string $kind, string $status = 'sent', array $with = []): Message
{
    return Message::create($with + [
        'booking_id' => $booking->id, 'kind' => $kind, 'station_id' => $booking->station_id,
        'starts_at' => $booking->starts_at, 'status' => $status, 'sent_at' => now(),
    ]);
}

function due(Booking $booking): ?string
{
    return DueMessage::for($booking->fresh(), now());
}

it('says booked first, and only once', function () {
    expect(due(toldBooking()))->toBe('booked')->and(due(toldBooking('booked')))->toBeNull();
});

it('says nothing once it has started, or to someone who should not hear', function (Closure $but) {
    $booking = toldBooking();
    $but($booking);
    expect(due($booking))->toBeNull();
})->with([
    'started' => [fn (Booking $b) => Carbon::setTestNow(ist('2026-12-10 20:00'))],
    'no number' => [fn (Booking $b) => $b->customer->update(['phone' => null])],
    'stopped' => [fn (Booking $b) => $b->customer->update(['messages_stopped_at' => now()])],
    'staff turned it off' => [fn (Booking $b) => $b->update(['whatsapp' => false])],
    'already playing' => [fn (Booking $b) => $b->update(['status' => 'checked_in'])],
    'missed' => [fn (Booking $b) => $b->update(['status' => 'no_show'])],
]);

it('tells of a staff cancel, once, and only if they knew of the booking', function () {
    $cancel = fn (Booking $b, ?User $by) => app(CancelBooking::class)->handle($b, now(), $by, 'Closed early');

    $cancel($known = toldBooking('booked'), $this->staff);
    expect(due($known))->toBe('cancelled');
    toldAbout($known, 'cancelled');
    expect(due($known))->toBeNull();

    $cancel($unknown = toldBooking(), $this->staff);
    $cancel($own = toldBooking('booked'), null);
    expect(due($unknown))->toBeNull()->and(due($own))->toBeNull();
});

it('tells of a change once the booking has been still for a minute', function () {
    $booking = toldBooking('booked');
    $booking->update(['station_id' => station('Snooker 2')->id]);
    $this->travel(59)->seconds();
    expect(due($booking))->toBeNull();
    $this->travel(1)->seconds();
    expect(due($booking))->toBe('changed');

    toldAbout($booking->fresh(), 'changed');
    expect(due($booking))->toBeNull();

    $booking->update(['starts_at' => ist('2026-12-10 20:30')]);
    $this->travel(60)->seconds();
    expect(due($booking))->toBe('changed');
});

it('reminds between two hours and one hour before', function (string $at, ?string $kind) {
    $booking = toldBooking('booked');
    Carbon::setTestNow(ist("2026-12-10 {$at}"));
    expect(due($booking))->toBe($kind);
})->with([['17:59:59', null], ['18:00', 'reminder'], ['18:59:59', 'reminder'], ['19:00', null]]);

it('reminds only of a booking made three hours ahead', function () {
    Carbon::setTestNow(ist('2026-12-10 17:00'));
    $early = toldBooking('booked');
    Carbon::setTestNow(ist('2026-12-10 17:01'));
    $late = toldBooking('booked');
    Carbon::setTestNow(ist('2026-12-10 18:30'));

    expect(due($early))->toBe('reminder')->and(due($late))->toBeNull();
});

it('reminds once for each start time, and not right after another message', function () {
    $booking = toldBooking('booked');
    Carbon::setTestNow(ist('2026-12-10 18:00'));
    toldAbout($booking, 'reminder');
    Carbon::setTestNow(ist('2026-12-10 18:30'));
    expect(due($booking))->toBeNull();

    $booking->update(['starts_at' => ist('2026-12-10 21:00'), 'ends_at' => ist('2026-12-10 22:00')]);
    Carbon::setTestNow(ist('2026-12-10 18:35'));
    toldAbout($booking->fresh(), 'changed');
    Carbon::setTestNow(ist('2026-12-10 19:34'));
    expect(due($booking))->toBeNull();
    Carbon::setTestNow(ist('2026-12-10 19:36'));
    expect(due($booking))->toBe('reminder');
});

it('waits for one being sent, and takes up one to retry', function () {
    $sending = toldBooking();
    toldAbout($sending, 'booked', 'sending');
    $retry = toldBooking();
    toldAbout($retry, 'booked', 'retry');

    expect(due($sending))->toBeNull()->and(due($retry))->toBe('booked');

    app(CancelBooking::class)->handle($retry, now(), $this->staff);
    expect(due($retry))->toBeNull();
});
