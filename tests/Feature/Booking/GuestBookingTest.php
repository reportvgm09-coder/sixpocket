<?php

use App\Counter\CheckInBooking;
use App\Counter\CounterBoard;
use App\Credit\Customers;
use App\Credit\RemoveCustomerDetails;
use App\Livewire\Counter;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->club = readyClub();
    Carbon::setTestNow(ist('2026-12-10 19:42'));
});

function guestForm(array $with = []): array
{
    return $with + [
        'game' => 'snooker', 'station' => (string) station('Snooker 2')->id,
        'date' => '2026-12-10', 'at' => '2026-12-10 21:00', 'minutes' => 60, 'phone' => '9876543210',
    ];
}

it('books with only a mobile number, and staff see the number', function () {
    $this->postJson('/api/bookings', guestForm())->assertCreated();

    $booking = Booking::sole();
    expect($booking->guest_name)->toBeNull()
        ->and($booking->customer->name)->toBe(Customer::UNNAMED)
        ->and($booking->customerName())->toBe('+91 98765 43210')
        ->and(CounterBoard::for($this->club, now())['bookings'][0]['customer'])->toBe('+91 98765 43210');
});

it('keeps a name when one is given, and refuses one too short to be one', function () {
    $this->postJson('/api/bookings', guestForm(['name' => ' R ']))->assertStatus(422)->assertJson(['field' => 'name']);
    $this->postJson('/api/bookings', guestForm(['name' => 'Ravi  Kumar']))->assertCreated();

    expect(Booking::sole()->guest_name)->toBe('Ravi Kumar')
        ->and(Customer::sole()->name)->toBe('Ravi Kumar');
});

it('leaves a known name alone when none is typed, and never shows it to whoever typed the number', function () {
    app(Customers::class)->forPhone('9876543210', 'Ravi Kumar');

    $answer = $this->postJson('/api/bookings', guestForm())->assertCreated();

    expect($answer->getContent())->not->toContain('Ravi')
        ->and(Customer::sole()->name)->toBe('Ravi Kumar')
        ->and(Booking::sole()->customerName())->toBe('Ravi Kumar');
    $this->get(Booking::sole()->url())->assertOk()->assertDontSee('Ravi');
});

it('starts a guest without a name with their number on the card, not on the bill', function () {
    $this->postJson('/api/bookings', guestForm())->assertCreated();
    $staff = User::factory()->staff($this->club)->create();
    Carbon::setTestNow(ist('2026-12-10 21:00'));

    $session = app(CheckInBooking::class)->handle(Booking::sole(), $staff, now());

    expect($session->customer_name)->toBeNull()
        ->and(collect(CounterBoard::for($this->club, now())['stations'])->firstWhere('name', 'Snooker 2')['session']['customer'])->toBe('+91 98765 43210');
});

it('still asks staff for the caller\'s name, and keeps their choice about WhatsApp', function () {
    $this->actingAs(User::factory()->staff($this->club)->create());
    $page = Livewire::test(Counter::class)->call('openPhone', station('Pool 1')->id)
        ->set('phoneTime', '2026-12-10 21:00')->set('phoneMinutes', 60)->set('phoneNumber', '98000 00001')
        ->call('savePhoneBooking');
    expect(Booking::count())->toBe(0);

    $page->set('phoneName', 'Amit')->set('phoneWhatsapp', false)->call('savePhoneBooking');
    expect(Booking::sole()->whatsapp)->toBeFalse()->and(Booking::sole()->guest_name)->toBeNull();

    // the next caller starts with it on again
    $page->call('openPhone', station('Pool 1')->id)->assertSet('phoneWhatsapp', true);
});

it('removes the typed name with the rest of someone\'s details', function () {
    $this->postJson('/api/bookings', guestForm(['name' => 'Ravi']))->assertCreated();

    app(RemoveCustomerDetails::class)->handle(Customer::sole(), null);

    expect(Booking::sole()->guest_name)->toBeNull();
});
