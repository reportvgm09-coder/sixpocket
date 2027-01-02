<?php

use App\Booking\Availability;
use App\Booking\BookingException;
use App\Booking\BookingRequest;
use App\Booking\CreateBooking;
use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\SpecialDay;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub(); // open 11 AM to 1 AM every day
    Carbon::setTestNow(ist('2026-12-10 19:42'));
});

/**
 * Snooker 2 tonight, 9 to 11 PM, for Rahul, unless told otherwise.
 */
function bookingRequest(array $with = []): BookingRequest
{
    $r = $with + [
        'game' => Game::Snooker, 'station' => 'Snooker 2', 'mode' => null,
        'date' => '2026-12-10', 'at' => '2026-12-10 21:00', 'minutes' => 120,
        'name' => 'Rahul', 'phone' => '98765 43210', 'source' => 'online', 'by' => null, 'token' => null,
    ];

    return new BookingRequest(
        game: $r['game'],
        stationId: $r['station'] ? station($r['station'])->id : null,
        mode: $r['mode'],
        date: ist($r['date']),
        startsAt: ist($r['at']),
        minutes: $r['minutes'],
        name: $r['name'],
        phone: $r['phone'],
        source: $r['source'],
        by: $r['by'],
        ip: '203.0.113.9',
        requestToken: $r['token'],
    );
}

function book(array $with = []): Booking
{
    return app(CreateBooking::class)->handle(test()->club, bookingRequest($with), now());
}

function bookingError(array $with = []): BookingException
{
    try {
        book($with);
    } catch (BookingException $e) {
        return $e;
    }
    throw new RuntimeException('Expected the booking to be refused.');
}

it('books a table and quotes the price', function () {
    $booking = book();

    expect($booking->status)->toBe(Booking::BOOKED)
        ->and($booking->station->name)->toBe('Snooker 2')
        ->and($booking->starts_at->format('Y-m-d H:i'))->toBe('2026-12-10 21:00')
        ->and($booking->ends_at->format('Y-m-d H:i'))->toBe('2026-12-10 23:00')
        ->and($booking->quoted_paise)->toBe(72000)
        ->and($booking->code)->toMatch('/^SP-[2-9A-HJKMNP-Z]{4}$/')
        ->and(strlen($booking->access_token))->toBe(40)
        ->and($booking->source)->toBe('online')
        ->and($booking->created_ip)->toBe('203.0.113.9')
        ->and($booking->customer->phone)->toBe('+919876543210')
        ->and($booking->customer->name)->toBe('Rahul')
        ->and(Activity::where('action', 'booking.created')->where('subject_id', $booking->id)->exists())->toBeTrue();
});

it('prices a PS5 by players', function () {
    expect(book(['game' => Game::Ps5, 'station' => 'PS5 1', 'mode' => PlayerMode::Double, 'minutes' => 90])->quoted_paise)->toBe(37500)
        ->and(book(['game' => Game::Ps5, 'station' => 'PS5 2', 'phone' => '98765 00000'])->mode)->toBe(PlayerMode::Single)
        ->and(book(['station' => 'Snooker 1', 'mode' => PlayerMode::Double, 'phone' => '98765 11111'])->mode)->toBeNull();
});

it('gives "Any" the lowest-numbered free table', function () {
    expect(book(['station' => null])->station->name)->toBe('Snooker 1')
        ->and(book(['station' => null, 'phone' => '98765 00000'])->station->name)->toBe('Snooker 2');
});

it('refuses a slot someone else just took', function () {
    book(['phone' => '98765 00000']);

    $e = bookingError();

    expect($e->reason)->toBe('taken')
        ->and($e->getMessage())->toBe('Someone just booked that time.')
        ->and(Booking::where('station_id', station('Snooker 2')->id)->count())->toBe(1);
});

it('refuses "Any" when every table of the game is taken', function () {
    book(['station' => 'Snooker 1', 'phone' => '98765 00000']);
    book(['station' => 'Snooker 2', 'phone' => '98765 11111']);

    expect(bookingError(['station' => null])->reason)->toBe('taken');
});

it('refuses a third upcoming booking for one number online, but not by phone', function () {
    book(['at' => '2026-12-10 20:00', 'minutes' => 60]);
    book(['at' => '2026-12-10 22:00', 'minutes' => 60]);

    $e = bookingError(['station' => 'Snooker 1']);
    expect($e->reason)->toBe('limit')
        ->and($e->getMessage())->toBe('This number already has 2 upcoming bookings. Call or WhatsApp us to book more.');

    $staff = User::factory()->staff($this->club)->create();
    expect(book(['station' => 'Snooker 1', 'source' => 'phone', 'by' => $staff])->source)->toBe('phone');
});

it('returns the same booking for a repeated request token', function () {
    $first = book(['token' => 'tab-1-attempt-1', 'at' => '2026-12-10 20:00', 'minutes' => 60]);
    book(['token' => 'tab-1-attempt-2', 'at' => '2026-12-10 22:00', 'minutes' => 60]);

    // A retry of the first press comes back with the first booking, not the 2-booking limit.
    $again = book(['token' => 'tab-1-attempt-1', 'at' => '2026-12-10 20:00', 'minutes' => 60]);

    expect($again->id)->toBe($first->id)
        ->and(Booking::count())->toBe(2);
});

it('ignores no-shows and passed bookings when counting upcoming ones', function () {
    bookingAt(station('Snooker 1'), '2026-12-09 20:00', 60, 'no_show', '+919876543210');
    bookingAt(station('Snooker 1'), '2026-12-10 19:00', 60, 'booked', '+919876543210'); // past its grace, not marked yet
    book(['at' => '2026-12-10 20:00', 'minutes' => 60]);

    expect(book(['at' => '2026-12-10 22:00', 'minutes' => 60])->status)->toBe('booked');
});

it('checks the name, number, duration and time', function (array $with, string $field, string $message) {
    $e = bookingError($with);

    expect($e->reason)->toBe('invalid')
        ->and($e->field)->toBe($field)
        ->and($e->getMessage())->toBe($message)
        ->and(Booking::count())->toBe(0);
})->with([
    'one-letter name' => [['name' => ' R '], 'name', 'Enter your name (2 to 40 letters).'],
    'long name' => [['name' => str_repeat('a', 41)], 'name', 'Enter your name (2 to 40 letters).'],
    'short number' => [['phone' => '12345'], 'phone', 'Enter a 10-digit mobile number.'],
    'landline-like number' => [['phone' => '22 2345 6789'], 'phone', 'Check the number. Indian mobile numbers start with 6, 7, 8 or 9.'],
    '45 minutes' => [['minutes' => 45], 'minutes', 'Pick one of the lengths shown.'],
    'off the half hour' => [['at' => '2026-12-10 21:15'], 'time', 'Pick one of the times shown.'],
    'before opening' => [['date' => '2026-12-11', 'at' => '2026-12-11 10:00', 'minutes' => 60], 'time', 'Pick one of the times shown.'],
    'another day than the date' => [['at' => '2026-12-11 21:00'], 'time', 'Pick one of the times shown.'],
    'past closing' => [['at' => '2026-12-11 00:30', 'minutes' => 60], 'time', 'Pick one of the times shown.'],
    'passed' => [['at' => '2026-12-10 19:30', 'minutes' => 60], 'time', 'That time has passed.'],
    'beyond the window' => [['date' => '2026-12-13', 'at' => '2026-12-13 21:00'], 'date', 'Bookings open 3 days ahead.'],
    'a passed date' => [['date' => '2026-12-09', 'at' => '2026-12-09 21:00'], 'date', 'Bookings open 3 days ahead.'],
    'a table of another game' => [['station' => 'Pool 1'], 'station', 'Pick one of the tables shown.'],
]);

it('books after midnight on the night in progress', function () {
    expect(book(['at' => '2026-12-11 00:00', 'minutes' => 60])->starts_at->format('Y-m-d H:i'))->toBe('2026-12-11 00:00');
});

it('says when the club is closed that day', function () {
    SpecialDay::create(['club_id' => $this->club->id, 'date' => '2026-12-11', 'closed' => true]);

    $e = bookingError(['date' => '2026-12-11', 'at' => '2026-12-11 21:00']);

    expect($e->reason)->toBe('closed')->and($e->getMessage())->toBe("We're closed that day.");
});

it('lets staff book a phone caller 30 days ahead', function () {
    $staff = User::factory()->staff($this->club)->create();

    $booking = book(['date' => '2027-01-08', 'at' => '2027-01-08 21:00', 'source' => 'phone', 'by' => $staff]);
    expect($booking->source)->toBe('phone')->and($booking->created_by)->toBe($staff->id);

    expect(bookingError(['date' => '2027-01-09', 'at' => '2027-01-09 21:00', 'source' => 'phone', 'by' => $staff])->getMessage())
        ->toBe('Bookings open 30 days ahead.');
});

it('refuses a number the owner blocked from booking online', function () {
    Customer::create(['phone' => '+919876543210', 'name' => 'Rahul', 'blocked_at' => now()]);

    $e = bookingError();

    expect($e->reason)->toBe('blocked')->and($e->getMessage())->toBe('Please call us to book.');
});

it('keeps the slot free after a refused booking', function () {
    bookingError(['name' => 'R']);

    expect(collect(Availability::startTimes($this->club, Game::Snooker, station('Snooker 2'), ist('2026-12-10'), now()))
        ->contains(fn ($s) => $s['at']->format('H:i') === '21:00'))->toBeTrue();
});
