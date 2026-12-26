<?php

use App\Counter\CheckInBooking;
use App\Counter\CounterBoard;
use App\Credit\Customers;
use App\Livewire\Counter;
use App\Members\MakeMember;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->actingAs($this->staff);
});

it('makes a member from the customer sheet, asking for a missing name', function () {
    $customer = app(Customers::class)->forPhone('9876543210');

    $page = Livewire::test(Counter::class)->call('openCustomer', $customer->id)
        ->assertSee('Make member')->assertSee('Their name')
        ->call('makeMember');
    expect(Membership::count())->toBe(0);

    $page->set('memberName', 'Ravi')->call('makeMember')
        ->assertSee('Member')->assertSee('since 10 Dec 2026')->assertDontSee('Make member');
    expect(Membership::sole()->customer->name)->toBe('Ravi');
});

it('marks members in the list, on bookings and while they play', function () {
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 15:10');
    $guest = bookingAt(station('Pool 1'), '2026-12-10 15:10', phone: '+919800000002');
    app(MakeMember::class)->handle($this->club, Customer::where('phone', '+919800000001')->sole(), $this->staff);

    $board = CounterBoard::for($this->club, now());
    expect(array_column($board['bookings'], 'member'))->toBe(['Member', null]);

    Livewire::test(Counter::class)->call('openCustomers')->assertSeeHtml('tag tag-member')
        ->call('openBooking', $guest->id)->assertDontSeeHtml('<dt>Customer</dt>')
        ->call('openBooking', $booking->id)->assertSeeHtml('<dt>Customer</dt>');

    app(CheckInBooking::class)->handle($booking, $this->staff, now());
    $card = collect(CounterBoard::for($this->club, now())['stations'])->firstWhere('name', 'Snooker 1');
    expect($card['session']['member'])->toBe('Member');
});

it('shows Exclusive in place of Member everywhere', function () {
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 15:10');
    $customer = Customer::where('phone', '+919800000001')->sole();
    app(MakeMember::class)->handle($this->club, $customer, $this->staff)->update(['type' => Membership::EXCLUSIVE]);
    $badge = '<b class="tag tag-exclusive">Exclusive</b>';

    $page = Livewire::test(Counter::class);
    foreach ([['openCustomers'], ['openCustomer', $customer->id], ['openBooking', $booking->id]] as $open) {
        $page->call(...$open)->assertSeeHtml($badge)->assertDontSeeHtml('tag-member');
    }
    app(CheckInBooking::class)->handle($booking, $this->staff, now());
    Livewire::test(Counter::class)->assertSeeHtml($badge)->assertDontSeeHtml('tag-member');
});
