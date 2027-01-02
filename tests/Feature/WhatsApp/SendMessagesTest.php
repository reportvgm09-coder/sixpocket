<?php

use App\Booking\CancelBooking;
use App\Counter\MoveBooking;
use App\Livewire\Counter;
use App\Members\MakeMember;
use App\Models\Booking;
use App\Models\Message;
use App\Models\User;
use App\WhatsApp\SendBookingMessage;
use App\WhatsApp\SendFailed;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 12:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->wa = messagesOn();
});

function laterBooking(array $with = []): Booking
{
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 20:00');
    $booking->update($with + ['quoted_paise' => 36000]);

    return $booking->fresh();
}

function moveTo(Booking $booking, string $table, ?string $start = null): void
{
    app(MoveBooking::class)->handle($booking->fresh(), station($table), test()->staff, now(), $start ? ist($start) : null);
}

it('sends each message with the booking’s details', function () {
    $booking = laterBooking();
    $link = $booking->code.'?k='.$booking->access_token;
    sendMessages();
    sendMessages();

    [$sent] = $this->wa->sent;
    expect($this->wa->sent)->toHaveCount(1)
        ->and($sent['phone'])->toBe('+919800000001')
        ->and($sent['template']->name)->toBe('booking_confirmed')
        ->and($sent['template']->header)->toBe($booking->code)
        ->and($sent['template']->body)->toBe(['Amit', 'Snooker 1', 'Thu 10 Dec, 8:00 to 9:00 PM', '₹360', '15'])
        ->and($sent['template']->button)->toBe($link);
    $message = Message::sole();
    expect($message->status)->toBe('sent')->and($message->wa_id)->toBe($sent['id'])->and($sent['reference'])->toBe($message->id);

    moveTo($booking, 'Snooker 2', '2026-12-10 20:30');
    $this->travel(60)->seconds();
    sendMessages();
    expect($this->wa->sent[1]['template']->body)->toBe(['Amit', 'Snooker 2', 'Thu 10 Dec, 8:30 to 9:30 PM']);

    Carbon::setTestNow(ist('2026-12-10 18:30'));
    sendMessages();
    expect($this->wa->sent[2]['template']->header)->toBe('8:30 PM');

    app(CancelBooking::class)->handle($booking, now(), $this->staff);
    sendMessages();
    expect($this->wa->names())->toBe(['booking_confirmed', 'booking_changed', 'booking_reminder', 'booking_cancelled'])
        ->and($this->wa->sent[3]['template']->button)->toBeNull();
});

it('gives one message for several quick moves, and none for a move undone', function () {
    $booking = laterBooking();
    sendMessages();
    foreach (['Snooker 2', 'Snooker 1', 'Snooker 2'] as $table) {
        moveTo($booking, $table);
        $this->travel(15)->seconds();
        sendMessages();
    }
    $this->travel(60)->seconds();
    sendMessages();
    expect($this->wa->names())->toBe(['booking_confirmed', 'booking_changed']);

    moveTo($booking, 'Snooker 1');
    $this->travel(20)->seconds();
    moveTo($booking, 'Snooker 2');
    $this->travel(5)->minutes();
    sendMessages();
    expect($this->wa->sent)->toHaveCount(2);
});

it('sends once when two processes try together', function () {
    $booking = laterBooking();
    $this->wa->during = fn () => app(SendBookingMessage::class)->handle($booking, now());
    sendMessages();

    expect($this->wa->tries)->toBe(1)->and(Message::count())->toBe(1);
});

it('tries again each minute for a quarter of an hour, with the latest details', function () {
    $booking = laterBooking();
    $this->wa->fails = new SendFailed('WhatsApp is having trouble.', SendFailed::RETRY);
    sendMessages();
    expect(Message::sole()->status)->toBe('retry')->and(Message::sole()->reason)->toBe('WhatsApp is having trouble.');

    moveTo($booking, 'Snooker 2');
    $this->travel(1)->minutes();
    $this->wa->fails = null;
    sendMessages();
    expect($this->wa->names())->toBe(['booking_confirmed'])->and($this->wa->sent[0]['template']->body[1])->toBe('Snooker 2')
        ->and(Message::sole()->status)->toBe('sent')->and(Message::sole()->reason)->toBeNull();
    $this->travel(2)->minutes();
    sendMessages();
    expect($this->wa->sent)->toHaveCount(1);
});

it('gives up after a quarter of an hour', function () {
    laterBooking();
    $this->wa->fails = new SendFailed('WhatsApp is having trouble.', SendFailed::RETRY);
    foreach (range(0, 20) as $minute) {
        sendMessages();
        $this->travel(1)->minutes();
    }
    expect($this->wa->tries)->toBe(16)->and(Message::sole()->status)->toBe('failed')
        ->and(Message::sole()->reason)->toBe('WhatsApp is having trouble.');
});

it('never sends again what may have arrived, or can never arrive', function (string $kind) {
    laterBooking();
    $this->wa->fails = new SendFailed('Why.', $kind);
    sendMessages();
    $this->wa->fails = null;
    $this->travel(1)->minutes();
    sendMessages();

    expect($this->wa->tries)->toBe(1)->and(Message::sole()->status)->toBe('failed')->and(Message::sole()->reason)->toBe('Why.');
})->with([SendFailed::UNKNOWN, SendFailed::NEVER]);

it('does not repeat a message whose sender died', function () {
    $this->wa->during = fn () => throw new RuntimeException('killed');
    $booking = laterBooking();
    rescue(fn () => app(SendBookingMessage::class)->handle($booking, now()), report: false);
    expect(Message::sole()->status)->toBe('sending');

    $this->travel(5)->minutes();
    sendMessages();
    expect(Message::sole()->status)->toBe('sending');
    $this->travel(1)->minutes();
    sendMessages();
    expect(Message::sole()->status)->toBe('failed')->and(Message::sole()->reason)->toBe(SendFailed::NO_ANSWER)
        ->and($this->wa->sent)->toBe([]);
});

it('carries on after one booking goes wrong', function () {
    laterBooking();
    bookingAt(station('Pool 1'), '2026-12-10 20:00', phone: '+919800000002');
    $this->wa->during = fn () => throw new RuntimeException('odd');
    sendMessages();
    expect($this->wa->sent)->toHaveCount(1);
});

it('greets by name, but never passes on an advert or a link', function (?string $typed, string $hello) {
    laterBooking(['guest_name' => $typed]);
    sendMessages();
    expect($this->wa->sent[0]['template']->body[0])->toBe($hello);
})->with([
    ['Ravi', 'Ravi'], ["Anne-Marie D'Souza", "Anne-Marie D'Souza"], ['रवि कुमार', 'रवि कुमार'], ['Dr. Ravi K.', 'Dr. Ravi K.'],
    ['bit.ly', 'there'], ['win at evil.com', 'there'], ['Call 9800000000', 'there'], ['http://x', 'there'],
    ['Free cash prizes every day', 'there'], [null, 'Amit'],
]);

it('calls a member by their own name, and someone unknown "there"', function () {
    $booking = laterBooking(['guest_name' => 'Joker']);
    app(MakeMember::class)->handle($this->club, $booking->customer, $this->staff);
    $unnamed = bookingAt(station('Pool 1'), '2026-12-10 20:00', phone: '+919800000002');
    $unnamed->customer->update(['name' => 'Customer']);
    sendMessages();

    expect(array_map(fn ($m) => $m['template']->body[0], $this->wa->sent))->toEqualCanonicalizing(['Amit', 'there']);
});

it('covers only bookings made after a message was switched on', function () {
    $this->club->fresh()->update(['wa_booked_since' => null, 'wa_changed_since' => null]);
    $old = laterBooking();
    sendMessages();
    expect($this->wa->sent)->toBe([])->and(Message::sole()->status)->toBe('skipped');

    $this->travel(1)->minutes();
    messagesOn();
    $this->wa = fakeWhatsApp();
    moveTo($old, 'Snooker 2');
    $this->travel(1)->minutes();
    sendMessages();
    expect($this->wa->sent)->toBe([]);

    $new = bookingAt(station('Pool 1'), '2026-12-10 20:00');
    sendMessages();
    expect($this->wa->names())->toBe(['booking_confirmed'])->and($this->wa->sent[0]['template']->header)->toBe($new->code);
});

it('does nothing when WhatsApp is not set up', function () {
    $this->wa->ready = false;
    laterBooking();
    sendMessages();
    expect($this->wa->tries)->toBe(0)->and(Message::count())->toBe(0);
});

it('tells an online customer at once, without keeping them waiting', function () {
    $form = ['game' => 'pool', 'station' => 'any', 'date' => '2026-12-10', 'at' => '2026-12-10 19:00', 'minutes' => 60, 'phone' => '9876543210', 'request_token' => 'a'];
    $this->postJson('/api/bookings', $form)->assertCreated();
    $this->postJson('/api/bookings', $form)->assertCreated();
    expect($this->wa->names())->toBe(['booking_confirmed']);

    // Whatever goes wrong afterwards can't reach the answer.
    $this->wa->during = fn () => throw new RuntimeException('slow or broken');
    $this->postJson('/api/bookings', ['at' => '2026-12-10 20:00', 'request_token' => 'b'] + $form)->assertCreated();
});

it('says on the site and the counter that messages go out, only when they do', function () {
    $line = 'We’ll send your booking details on WhatsApp.';
    $this->get('/book')->assertSee($line);
    $this->wa->ready = false;
    $this->get('/book')->assertDontSee($line);

    $this->actingAs($this->staff);
    Livewire\Livewire::test(Counter::class)->call('openPhone')->assertSee('Send on WhatsApp');
    $this->club->fresh()->update(array_fill_keys(['wa_booked_since', 'wa_reminder_since', 'wa_changed_since', 'wa_cancelled_since'], null));
    Livewire\Livewire::test(Counter::class)->call('openPhone')->assertDontSee('Send on WhatsApp');
});
