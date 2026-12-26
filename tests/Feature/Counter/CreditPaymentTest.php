<?php

use App\Counter\AddMenuItem;
use App\Counter\OpenCafeBill;
use App\Counter\SetBillCustomer;
use App\Credit\Balance;
use App\Credit\Customers;
use App\Livewire\Counter;
use App\Models\Bill;
use App\Models\CreditEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->owner = User::factory()->owner($this->club)->create();
    $this->ravi = app(Customers::class)->forPhone('9876543210', 'Ravi');
});

/** Ravi's open ₹500 bill. */
function ravisBill(?int $limitRupees = null): Bill
{
    if ($limitRupees !== null) {
        letPlayOnCredit(test()->ravi, $limitRupees);
    }
    $bill = app(OpenCafeBill::class)->handle(test()->club, test()->staff);
    app(AddMenuItem::class)->handle($bill, menuItem(test()->club, 'Platter', 500), test()->staff);

    return app(SetBillCustomer::class)->handle($bill, '9876543210', null, test()->staff);
}

it('pays a member\'s bill on credit', function () {
    $bill = ravisBill(2000);
    Livewire::actingAs($this->staff)->test(Counter::class)
        ->call('openBill', $bill->id)->assertSee('On credit')
        ->call('pay', 'credit', 50000);

    expect($bill->fresh()->status)->toBe(Bill::PAID)->and(Balance::of($this->club, $this->ravi))->toBe(50000);
});

it('says why credit was refused, to the owner too', function () {
    $bill = ravisBill(300);
    foreach ([$this->staff, $this->owner] as $user) {
        Livewire::actingAs($user)->test(Counter::class)
            ->call('openBill', $bill->id)
            ->call('pay', 'credit', 50000)
            ->assertDispatched('toast', text: "That's over the club's credit limit. ₹300 of ₹300 left.")
            ->assertDontSee('Allow anyway');
    }

    expect($bill->fresh()->status)->toBe(Bill::OPEN)->and(CreditEntry::count())->toBe(0);
});

it('only offers credit for someone who has it', function () {
    $bill = ravisBill();
    $sheet = fn () => Livewire::actingAs($this->owner)->test(Counter::class)->call('openBill', $bill->id)->assertSee('Cash');
    $sheet()->assertDontSee('On credit');

    letPlayOnCredit($this->ravi)->update(['credit' => false]);
    $sheet()->assertDontSee('On credit');

    letPlayOnCredit($this->ravi);
    $sheet()->assertSee('On credit');
});

it('splits a bill between cash and credit', function () {
    $bill = ravisBill(2000);
    Livewire::actingAs($this->staff)->test(Counter::class)
        ->call('openBill', $bill->id)
        ->set('split.cash', '200')->set('split.credit', '300')
        ->call('pay');

    expect(Balance::of($this->club, $this->ravi))->toBe(30000)->and($bill->payments()->count())->toBe(2);
});

it('lists credit on the invoice, never the total balance', function () {
    CreditEntry::create(['club_id' => $this->club->id, 'customer_id' => $this->ravi->id, 'type' => 'charge', 'amount_paise' => 77700, 'source' => 'counter']);
    $bill = ravisBill(2000);
    Livewire::actingAs($this->staff)->test(Counter::class)->call('openBill', $bill->id)->call('pay', 'credit', 50000);

    $this->get($bill->fresh()->invoiceUrl())->assertOk()
        ->assertSee('On credit')->assertSee('₹500')
        ->assertDontSee('1,277')->assertDontSee('owes');
});
