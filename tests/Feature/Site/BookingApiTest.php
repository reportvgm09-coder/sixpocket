<?php

use App\Models\Booking;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    $this->club->update(['maps_url' => 'https://maps.google.com/?q=Six+Pocket']);
    Carbon::setTestNow(ist('2026-12-10 19:42'));
});

function bookingForm(array $with = []): array
{
    return $with + [
        'game' => 'snooker', 'station' => (string) station('Snooker 2')->id, 'mode' => '',
        'date' => '2026-12-10', 'at' => '2026-12-10 21:00', 'minutes' => 120,
        'name' => 'Rahul', 'phone' => '98765 43210', 'website' => '', 'request_token' => 'tab-1',
    ];
}

it('books and answers with the details', function () {
    $json = $this->postJson('/api/bookings', bookingForm())->assertCreated()->json();
    $booking = Booking::sole();

    expect($json['code'])->toBe($booking->code)
        ->and($json['url'])->toBe($booking->url())
        ->and($json['url'])->toContain('/b/'.$booking->code.'?k=')
        ->and($json['station'])->toBe('Snooker 2')
        ->and($json['when'])->toBe('Thu 10 Dec · 9:00–11:00 PM')
        ->and($json['duration'])->toBe('2 h')
        ->and($json['price'])->toBe('₹720')
        ->and($json['maps_url'])->toBe('https://maps.google.com/?q=Six+Pocket')
        ->and($json['whatsapp_text'])->toContain($booking->code)->toContain($booking->url())
        ->and($booking->created_ip)->toBe('127.0.0.1');
});

it('books any table of a game, and a PS5 for two', function () {
    $this->postJson('/api/bookings', bookingForm(['station' => 'any']))->assertCreated()->assertJson(['station' => 'Snooker 1']);
    $this->postJson('/api/bookings', bookingForm([
        'game' => 'ps5', 'station' => 'any', 'mode' => 'double', 'minutes' => 90, 'phone' => '98765 00000', 'request_token' => 'tab-2',
    ]))->assertCreated()->assertJson(['station' => 'PS5 1', 'price' => '₹375', 'players' => '2 players']);
});

it('says when someone just took the slot', function () {
    bookingAt(station('Snooker 2'), '2026-12-10 22:00');

    $this->postJson('/api/bookings', bookingForm())
        ->assertStatus(422)
        ->assertExactJson(['error' => 'taken', 'message' => 'Someone just booked that time.', 'field' => null]);
});

it('says when the number already holds two bookings', function () {
    bookingAt(station('Snooker 1'), '2026-12-10 20:00', 60, 'booked', '+919876543210');
    bookingAt(station('Pool 1'), '2026-12-10 20:00', 60, 'booked', '+919876543210');

    $this->postJson('/api/bookings', bookingForm())->assertStatus(422)->assertJson(['error' => 'limit']);
});

it('names the field that is wrong', function () {
    $this->postJson('/api/bookings', bookingForm(['phone' => '12345']))
        ->assertStatus(422)
        ->assertJson(['error' => 'invalid', 'field' => 'phone', 'message' => 'Enter a 10-digit mobile number.']);
});

it('refuses bad input before booking anything', function (array $with) {
    $this->postJson('/api/bookings', bookingForm($with))->assertStatus(422)->assertJson(['error' => 'invalid']);

    expect(Booking::count())->toBe(0);
})->with([
    'unknown game' => [['game' => 'darts']],
    'bad date' => [['date' => 'tomorrow']],
    'bad time' => [['at' => '9 PM']],
    'non-number station' => [['station' => 'snooker-2']],
    'filled honeypot' => [['website' => 'http://spam.example']],
]);

it('slows down one address after 10 tries an hour', function () {
    foreach (range(1, 10) as $i) {
        $this->postJson('/api/bookings', bookingForm(['phone' => '98000000'.sprintf('%02d', $i), 'name' => 'x']))->assertStatus(422);
    }

    $this->postJson('/api/bookings', bookingForm())
        ->assertStatus(429)
        ->assertExactJson(['error' => 'throttled', 'message' => 'Too many tries. Please wait a few minutes or call us.']);
});

it('slows down one number after 6 tries an hour, from any address', function () {
    foreach (range(1, 6) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
            ->postJson('/api/bookings', bookingForm(['name' => 'x']))->assertStatus(422);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
        ->postJson('/api/bookings', bookingForm())->assertStatus(429);
});
