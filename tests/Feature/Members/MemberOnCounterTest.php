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
use Illuminate\Support\Facades\Hash;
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

    // their code is shown once, until the sheet is opened again
    $code = $page->get('memberCode');
    expect(Hash::check($code, Membership::sole()->code_hash))->toBeTrue();
    $page->assertSee('Their login code')->assertSee($code)
        ->call('openCustomer', $customer->id)->assertDontSee('Their login code')->assertDontSee('No login code yet');

    // and staff can give a new one
    $page->assertSee('New login code')->call('newLoginCode')->assertSee('Their login code');
    expect(Hash::check($page->get('memberCode'), Membership::sole()->code_hash))->toBeTrue();
    Membership::sole()->update(['code_hash' => null]);
    $page->call('openCustomer', $customer->id)->assertSee('No login code yet')->assertSee('Give login code');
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

it('adds a customer at the counter, and shows a new member\'s code', function () {
    $page = Livewire::test(Counter::class)->call('openCustomers')->assertSee('Add customer')
        ->set('customerSearch', '98111 12222')->call('openAddCustomer')->assertSet('newPhone', '98111 12222')
        ->call('addCustomer');
    expect(Customer::count())->toBe(0); // no name yet

    $page->set('newName', 'Asha')->set('newMember', true)->call('addCustomer')
        ->assertSet('sheet', 'customer')->assertSee('Asha')->assertSee('Their login code');
    expect(Hash::check($page->get('memberCode'), Membership::sole()->code_hash))->toBeTrue();

    // the same number again opens them, unchanged
    $page->call('openAddCustomer')->set('newName', 'Other')->set('newPhone', '09811112222')->set('newMember', true)->call('addCustomer')
        ->assertSet('sheet', 'customer')->assertSet('memberCode', null)->assertSee('Asha');
    expect(Customer::sole()->name)->toBe('Asha')->and(Membership::count())->toBe(1);
});
