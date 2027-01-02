<?php

use App\Counter\CashDrawer;
use App\Credit\Balance;
use App\Credit\Customers;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Activity;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->owner = owner();
    $this->club = Club::current();
    $this->ravi = app(Customers::class)->forPhone('9876543210', 'Ravi');
    $this->meera = app(Customers::class)->forPhone('9800000002', 'Meera');
    CreditEntry::create(['club_id' => $this->club->id, 'customer_id' => $this->ravi->id, 'type' => 'charge', 'amount_paise' => 50000, 'source' => 'counter']);
});

function viewing(Customer $customer)
{
    return Livewire::test(ViewCustomer::class, ['record' => $customer->id]);
}

it('lists customers with what they owe, and filters', function () {
    letPlayOnCredit($this->meera);

    Livewire::test(ListCustomers::class)
        ->assertCanSeeTableRecords([$this->ravi, $this->meera])
        ->assertSee('₹500')
        ->filterTable('owes')
        ->assertCanSeeTableRecords([$this->ravi])->assertCanNotSeeTableRecords([$this->meera]);
});

it('makes a member with their type in one go, and changes it later', function () {
    viewing($this->ravi)->assertActionHidden('memberSettings')
        ->callAction('makeMember', ['name' => 'Ravi', 'type' => 'exclusive'])->assertHasNoActionErrors()
        ->assertSee('Exclusive')->assertSee('Can owe up to ₹2,000');
    expect(Membership::sole())->type->toBe('exclusive');

    viewing($this->ravi)->callAction('memberSettings', ['type' => 'member'])->assertHasNoActionErrors()
        ->assertSee('Can owe up to ₹2,000')->assertDontSee('Can play on credit');
    expect(Membership::sole())->type->toBe('member')
        ->and(Activity::where('action', 'member.changed')->count())->toBe(2);
});

it('filters members and exclusive members', function () {
    letPlayOnCredit($this->ravi);
    letPlayOnCredit($this->meera)->update(['type' => Membership::EXCLUSIVE]);

    Livewire::test(ListCustomers::class)->assertSee('Exclusive')
        ->filterTable('members')->assertCanSeeTableRecords([$this->ravi, $this->meera])
        ->resetTableFilters()
        ->filterTable('exclusive')->assertCanSeeTableRecords([$this->meera])->assertCanNotSeeTableRecords([$this->ravi]);
});

it('records a repayment made to the owner, which leaves the drawer alone', function () {
    viewing($this->ravi)->callAction('recordRepayment', ['rupees' => 200, 'method' => 'cash'])->assertHasNoActionErrors();

    expect(CreditEntry::where('type', 'repayment')->sole())->source->toBe('panel')->amount_paise->toBe(-20000)
        ->and(CashDrawer::now($this->club, now()))->repaid_paise->toBe(0)
        ->and(Balance::of($this->club, $this->ravi))->toBe(30000);
    viewing($this->ravi)->assertSee('₹300');
});

it('writes off only with a reason', function () {
    viewing($this->ravi)->callAction('writeOff', ['rupees' => 500, 'reason' => ''])->assertHasActionErrors(['reason']);
    viewing($this->ravi)->callAction('writeOff', ['rupees' => 500, 'reason' => 'Moved away']);

    expect(Balance::of($this->club, $this->ravi))->toBe(0);
});

it('doesn\'t delete details while money is owed', function () {
    viewing($this->ravi)->callAction('deleteDetails')->assertNotified("Settle what's owed before deleting their details.");
    expect($this->ravi->fresh()->phone)->not->toBeNull();

    viewing($this->meera)->callAction('deleteDetails');
    expect($this->meera->fresh())->name->toBe('Removed')->phone->toBeNull();
});

it('refuses staff', function () {
    $this->actingAs(User::factory()->staff($this->club)->create());

    $this->get(CustomerResource::getUrl('index'))->assertForbidden();
    $this->get(CustomerResource::getUrl('view', ['record' => $this->ravi]))->assertForbidden();
    viewing($this->ravi)->assertForbidden();
});

it('shows money in the activity log in rupees', function () {
    viewing($this->ravi)->callAction('writeOff', ['rupees' => 500, 'reason' => 'Moved away']);

    expect(Activity::where('action', 'credit.written_off')->sole()->details())
        ->toContain('₹500')->not->toContain('50000');
});

it('adds a customer, as a member with a login code when asked', function () {
    $page = Livewire::test(ListCustomers::class)->assertActionVisible('addCustomer')
        ->callAction('addCustomer', ['name' => ' Asha  Rao ', 'phone' => '98111 12222', 'member' => true])->assertHasNoActionErrors();

    $asha = Customer::where('phone', '+919811112222')->sole();
    expect($asha->name)->toBe('Asha Rao')
        ->and(Membership::sole())->customer_id->toBe($asha->id)->code_hash->not->toBeNull()
        ->and(Activity::where('action', 'customer.added')->sole()->data)->toBe(['customer' => 'Asha Rao']);
    $page->assertRedirect(CustomerResource::getUrl('view', ['record' => $asha]));

    Livewire::test(ListCustomers::class)->callAction('addCustomer', ['name' => 'Kabir', 'phone' => '9811113333', 'member' => false]);
    expect(Customer::where('phone', '+919811113333')->sole()->isMember())->toBeFalse();
});

it('changes nothing when the number is known or wrong', function () {
    Livewire::test(ListCustomers::class)->callAction('addCustomer', ['name' => 'Someone else', 'phone' => '+91 98765 43210', 'member' => true])
        ->assertRedirect(CustomerResource::getUrl('view', ['record' => $this->ravi]));
    Livewire::test(ListCustomers::class)->callAction('addCustomer', ['name' => 'Asha', 'phone' => '1234567890', 'member' => false])
        ->assertNoRedirect();

    expect($this->ravi->fresh()->name)->toBe('Ravi')->and(Membership::count())->toBe(0)->and(Customer::count())->toBe(2);
});
