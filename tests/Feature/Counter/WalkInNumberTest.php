<?php

use App\Counter\CheckInBooking;
use App\Counter\OpenCafeBill;
use App\Livewire\Counter;
use App\Models\Bill;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->actingAs($this->staff);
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
        ->assertDispatched('toast', text: 'This bill has already been paid: Cash, taken by '.$bill->closer->name.'.');

    expect($bill->fresh()->customer_id)->toBeNull();
});
