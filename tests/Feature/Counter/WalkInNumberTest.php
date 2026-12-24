<?php

use App\Counter\CheckInBooking;
use App\Counter\OpenCafeBill;
use App\Credit\Customers;
use App\Livewire\Counter;
use App\Models\Bill;
use App\Models\Customer;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->actingAs($this->staff);
});

it('puts the customer on a walk-in\'s bill, with the name already known', function () {
    $ravi = app(Customers::class)->forPhone('9876543210', 'Ravi');

    Livewire::test(Counter::class)
        ->call('openStart', station('Snooker 1')->id)
        ->set('customerPhone', '98765 43210')
        ->assertSee('Ravi')->assertSee('New customer')
        ->call('start');

    expect(Bill::sole())->customer_id->toBe($ravi->id)->customer_name->toBe('Ravi')
        ->and(PlaySession::sole()->customer_name)->toBe('Ravi');
});

it('starts nothing for a number that isn\'t 10 digits', function () {
    Livewire::test(Counter::class)
        ->call('openStart', station('Snooker 1')->id)
        ->set('customerPhone', '12345')
        ->call('start')
        ->assertDispatched('toast', text: 'Enter a 10-digit mobile number.');

    expect(PlaySession::count())->toBe(0)->and(Bill::count())->toBe(0)->and(Customer::count())->toBe(0);
});

it('puts a checked-in booking\'s customer on its bill', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-10 15:00');
    app(CheckInBooking::class)->handle($booking, $this->staff, now());

    expect(Bill::sole()->customer_id)->toBe($booking->customer_id);
});

it('takes a number on an open café bill, and can take it off again', function () {
    $bill = app(OpenCafeBill::class)->handle($this->club, $this->staff, 'Sam');

    $counter = Livewire::test(Counter::class)
        ->call('openBill', $bill->id)
        ->set('customerPhone', '9800000009')
        ->call('saveCustomer')
        ->assertSee('+91 98000 00009');

    expect($bill->fresh()->customer)->phone->toBe('+919800000009')->name->toBe('Sam');

    $counter->call('removeCustomer');
    expect($bill->fresh()->customer_id)->toBeNull();
});

it('leaves a paid bill\'s customer alone', function () {
    $bill = paidBill();

    Livewire::test(Counter::class)
        ->call('openBill', $bill->id)
        ->set('customerPhone', '9800000009')
        ->call('saveCustomer')
        ->assertDispatched('toast', text: 'This bill has already been paid.');

    expect($bill->fresh()->customer_id)->toBeNull();
});
