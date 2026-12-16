<?php

use App\Counter\AddMenuItem;
use App\Counter\CounterBoard;
use App\Livewire\Counter;
use App\Models\Bill;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Payment;
use App\Models\PlaySession;
use App\Models\Station;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    Carbon::setTestNow(Carbon::parse('2026-12-10 19:00', 'Asia/Kolkata'));
});

function counter(): Testable
{
    return Livewire::actingAs(test()->staff)->test(Counter::class);
}

it('sends a guest to the sign-in page', function () {
    $this->get('/counter')->assertRedirect('/login');
});

it('shows staff all six stations', function () {
    $this->actingAs($this->staff)->get('/counter')
        ->assertOk()
        ->assertSeeLivewire(Counter::class)
        ->assertSeeInOrder(['Snooker 1', 'Snooker 2', 'Pool 1', 'Pool 2', 'PS5 1', 'PS5 2']);
});

it('refuses a signed-in user who has no role at this club', function () {
    $outsider = User::factory()->create();

    Livewire::actingAs($outsider)->test(Counter::class)->assertForbidden();
});

it('starts a table in two taps, then stops it onto a bill', function () {
    $page = counter()->call('openStart', station('Snooker 1')->id)
        ->assertSet('sheet', 'start')
        ->call('start');

    $session = PlaySession::sole();
    expect($session->station->name)->toBe('Snooker 1');

    $this->travel(72)->minutes();
    $page->call('openBill', $session->bill_id)
        ->call('stop', $session->id)
        ->assertSet('sheet', 'bill')
        ->assertSee('Snooker 1 · 72 min')
        ->assertSee('₹432');

    expect($session->fresh()->ended_at)->not->toBeNull()
        ->and($session->bill->status)->toBe('open');
});

it('starts a PS5 for two players with a name and an expected end', function () {
    counter()->call('openStart', station('PS5 1')->id)
        ->set('customerName', 'Kabir')
        ->set('mode', 'double')
        ->set('expectedMinutes', 90)
        ->call('start');

    $session = PlaySession::sole();
    expect($session->customer_name)->toBe('Kabir')
        ->and($session->segments->first()->mode->value)->toBe('double')
        ->and($session->expected_end_at->equalTo(now()->addMinutes(90)))->toBeTrue();
});

it('adds a café item and takes cash, then shows the invoice number', function () {
    $water = menuItem($this->club, 'Water', 20);

    counter()->call('openCafeBill')
        ->assertSet('sheet', 'bill')
        ->call('addItem', $water->id)
        ->call('addItem', $water->id)
        ->call('pay', 'cash', 4000)
        ->assertSee('SP1/2627/000001');

    expect(Bill::sole()->only('status', 'total_paise'))->toBe(['status' => 'paid', 'total_paise' => 4000]);
});

it('takes a split payment from the rupee fields', function () {
    $fries = menuItem($this->club, 'Fries', 100);

    counter()->call('openCafeBill')
        ->call('addItem', $fries->id)
        ->call('addItem', $fries->id)
        ->set('split', ['cash' => '150', 'upi' => '50', 'card' => ''])
        ->call('pay')
        ->assertSee('SP1/2627/000001');

    expect(Payment::pluck('amount_paise', 'method')->all())->toBe(['cash' => 15000, 'upi' => 5000]);
});

it('shows a refused action as a toast and keeps working', function () {
    $page = counter()->call('openStart', station('Snooker 1')->id)->call('start')
        ->call('openStart', station('Snooker 1')->id)->call('start')
        ->assertDispatched('toast', kind: 'error', text: 'Snooker 1 is already in use.')
        ->assertOk();

    $page->call('openStart', station('Snooker 2')->id)->call('start');
    expect(PlaySession::count())->toBe(2);
});

it('blocks and unblocks a station', function () {
    $page = counter()->call('openBlock', station('Pool 2')->id)
        ->set('blockReason', 'Cushion repair')
        ->call('block')
        ->assertSee('Cushion repair');

    expect(station('Pool 2')->activeBlock()?->reason)->toBe('Cushion repair');

    $page->call('unblock', station('Pool 2')->id);
    expect(station('Pool 2')->isFree())->toBeTrue();
});

it('does not act on another club\'s station', function () {
    $other = Club::factory()->create();
    $foreign = Station::create(['club_id' => $other->id, 'game' => 'pool', 'number' => 9, 'name' => 'Far Pool', 'map_x' => 0, 'map_y' => 0, 'map_w' => 80, 'map_h' => 140]);

    counter()->call('openStart', $foreign->id)->assertNotFound();
});

it('refuses a one-tap payment when the bill changed after it was shown', function () {
    $water = menuItem($this->club, 'Water', 20);
    $page = counter()->call('openCafeBill')->call('addItem', $water->id);

    // Someone at the café adds a second water from another device.
    app(AddMenuItem::class)->handle(Bill::sole(), $water, $this->staff);

    $page->call('pay', 'cash', 2000)
        ->assertDispatched('toast', kind: 'error', text: 'Payments add up to ₹20, the bill is ₹40.');
    expect(Bill::sole()->status)->toBe('open');

    $page->call('pay', 'cash', 4000)->assertSee('SP1/2627/000001');
    expect(Payment::sole()->amount_paise)->toBe(4000);
});

it('shows a due booking with a one-tap Check in that starts the timer', function () {
    $booking = bookingAt(station('Snooker 2'), '2026-12-10 19:15', 90);

    counter()->assertSee('Bookings')
        ->assertSeeInOrder(['Snooker 2', 'Amit', 'Check in'])
        ->call('checkIn', $booking->id)
        ->assertDispatched('toast', kind: 'ok', text: 'Snooker 2 started · Amit checked in.');

    expect(PlaySession::sole()->booking_id)->toBe($booking->id)
        ->and($booking->fresh()->status)->toBe('checked_in');
});

it("lists today's bookings and flags a number with two no-shows", function () {
    bookingAt(station('Pool 1'), '2026-12-03 19:00', 60, 'no_show');
    bookingAt(station('Pool 1'), '2026-12-05 19:00', 60, 'no_show');
    bookingAt(station('Pool 2'), '2026-12-10 21:00');

    counter()->call('openBookings')
        ->assertSet('sheet', 'bookings')
        ->assertSeeInOrder(["Today's bookings", '9:00', 'Pool 2', 'Amit', '2 no-shows']);
});

it('cancels a booking with a reason from its sheet', function () {
    $booking = bookingAt(station('Pool 2'), '2026-12-10 21:00');

    counter()->call('openBooking', $booking->id)
        ->assertSet('sheet', 'booking')
        ->call('cancelBooking')
        ->assertDispatched('toast', kind: 'error', text: 'Say why the booking is cancelled.')
        ->set('cancelReason', 'Customer called to cancel')
        ->call('cancelBooking')
        ->assertDispatched('toast', kind: 'ok', text: 'Booking '.$booking->code.' cancelled.');

    expect($booking->fresh())->status->toBe('cancelled')->cancel_reason->toBe('Customer called to cancel');
});

it('marks a no-show and checks in a no-show only when confirmed', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-10 18:50');

    counter()->call('noShow', $booking->id)
        ->call('checkIn', $booking->id)
        ->assertDispatched('toast', kind: 'error', text: 'Mark this no-show as arrived?')
        ->call('checkIn', $booking->id, true);

    expect($booking->fresh()->status)->toBe('checked_in');
});

it('warns of a clash on Start, then moves the booking and starts in one tap', function () {
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 19:40');

    counter()->call('openStart', station('Snooker 1')->id)
        ->call('start')
        ->assertSee('Amit has booked Snooker 1 at 7:40 PM.')
        ->assertSee("Move Amit's booking to Snooker 2", false)
        ->assertSee('Start until 7:40 PM')
        ->assertSee('Start anyway')
        ->call('moveClashAndStart')
        ->assertSet('sheet', null);

    expect(PlaySession::sole()->station->name)->toBe('Snooker 1')
        ->and($booking->fresh()->station->name)->toBe('Snooker 2');
});

it('starts a walk-in until the booked time, or anyway', function () {
    bookingAt(station('Snooker 1'), '2026-12-10 19:40');
    bookingAt(station('Pool 1'), '2026-12-10 19:40');

    counter()->call('openStart', station('Snooker 1')->id)->call('start')->call('startUntilClash');
    counter()->call('openStart', station('Pool 1')->id)->call('start')->call('start', true);

    expect(PlaySession::where('station_id', station('Snooker 1')->id)->sole()->expected_end_at->format('H:i'))->toBe('19:40')
        ->and(PlaySession::where('station_id', station('Pool 1')->id)->sole()->expected_end_at)->toBeNull();
});

it('moves a booking to another free table from its sheet', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-10 21:00');

    counter()->call('openBooking', $booking->id)
        ->assertSee('Move to Pool 2')
        ->call('moveBooking', station('Pool 2')->id)
        ->assertDispatched('toast', kind: 'ok', text: "Moved {$booking->code} to Pool 2.");

    expect($booking->fresh()->station->name)->toBe('Pool 2');
});

it('takes a phone booking past the 2-per-number limit and lists it today', function () {
    bookingAt(station('Pool 1'), '2026-12-11 19:00');
    bookingAt(station('Pool 2'), '2026-12-11 20:00');

    counter()->call('openPhone', station('Pool 1')->id)
        ->assertSet('sheet', 'phone')
        ->assertSee('9:00 PM')
        ->set('phoneTime', '2026-12-10 21:00')
        ->set('phoneMinutes', 90)
        ->set('phoneName', 'Amit')
        ->set('phoneNumber', '98000 00001')
        ->call('savePhoneBooking')
        ->assertSet('sheet', 'booking');

    $booking = Booking::latest('id')->first();
    expect($booking)->source->toBe('phone')->created_by->toBe($this->staff->id)
        ->and($booking->station->name)->toBe('Pool 1')
        ->and($booking->ends_at->format('H:i'))->toBe('22:30')
        ->and(collect(CounterBoard::for($this->club, now())['bookings'])->pluck('id'))->toContain($booking->id);
});

it('offers no Check in on the sheet of a booking for a later day', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-12 19:00');

    counter()->call('openBooking', $booking->id)
        ->assertSee('Cancel booking')
        ->assertDontSee('Check in');
});
