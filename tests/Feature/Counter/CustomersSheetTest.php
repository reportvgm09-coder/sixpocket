<?php

use App\Credit\Customers;
use App\Livewire\Counter;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->actingAs($this->staff);
    $this->ravi = person('9876543210', 'Ravi', 50000);
    $this->meera = person('9800000002', 'Meera');
});

function person(string $phone, string $name, int $owes = 0, ?Club $club = null): Customer
{
    $customer = app(Customers::class)->forPhone($phone, $name);
    if ($owes) {
        CreditEntry::create(['club_id' => ($club ?? test()->club)->id, 'customer_id' => $customer->id, 'type' => 'charge', 'amount_paise' => $owes, 'source' => 'counter']);
    }

    return $customer;
}

it('lists those who owe first, and searches by name or part of a number', function () {
    Livewire::test(Counter::class)
        ->call('openCustomers')
        ->assertSeeInOrder(['Ravi', 'Owes', 'Meera'])
        ->set('customerSearch', 'mee')->assertSee('Meera')->assertDontSee('Ravi')
        ->set('customerSearch', '76543')->assertSee('Ravi')->assertDontSee('Meera')
        ->set('customerSearch', '098765 43210')->assertSee('Ravi')
        ->set('customerSearch', 'zzz')->assertSee('Nobody found');
});

it('takes cash towards what they owe, and it reaches the drawer', function () {
    Livewire::test(Counter::class)
        ->call('openCustomer', $this->ravi->id)
        ->assertSee('Owes')->assertSee('₹500')
        ->set('repayRupees', '200')
        ->call('takePayment', 'cash')
        ->assertSee('₹300')
        ->assertSee('Undo')
        // a second tap has nothing left in the box
        ->call('takePayment', 'cash')
        ->assertDispatched('toast', text: 'Enter the amount in rupees.')
        ->call('openCash')
        ->assertSee('Credit repaid in cash');

    expect(CreditEntry::where('type', 'repayment')->sole()->amount_paise)->toBe(-20000);
});

it('offers undo only for your own recent repayment, and undoes it', function () {
    $counter = Livewire::test(Counter::class)
        ->call('openCustomer', $this->ravi->id)
        ->set('repayRupees', '200')->call('takePayment', 'upi');
    $entry = CreditEntry::where('type', 'repayment')->sole();

    Livewire::actingAs(User::factory()->staff($this->club)->create())->test(Counter::class)
        ->call('openCustomer', $this->ravi->id)->assertDontSee('Undo');

    $this->actingAs($this->staff);
    $counter->call('undoRepayment', $entry->id);

    expect(CreditEntry::where('type', 'repayment')->count())->toBe(0);
});

it('shows only this club\'s money', function () {
    $sam = person('9800000003', 'Sam', 12300, Club::factory()->create());

    Livewire::test(Counter::class)->call('openCustomer', $sam->id)
        ->assertDontSee('₹123')->assertSee('Nothing owed');
});
