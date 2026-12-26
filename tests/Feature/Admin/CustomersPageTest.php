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
        ->assertCanSeeTableRecords([$this->ravi])->assertCanNotSeeTableRecords([$this->meera])
        ->resetTableFilters()
        ->filterTable('credit')
        ->assertCanSeeTableRecords([$this->meera])->assertCanNotSeeTableRecords([$this->ravi]);
});

it('makes a member with their type and credit in one go, and changes both later', function () {
    viewing($this->ravi)->assertActionHidden('memberSettings')
        ->callAction('makeMember', ['name' => 'Ravi', 'type' => 'exclusive', 'credit' => true])->assertHasNoActionErrors()
        ->assertSee('Exclusive')->assertSee('Can play on credit, up to ₹2,000');
    expect(Membership::sole())->type->toBe('exclusive')->credit->toBeTrue();

    viewing($this->ravi)->callAction('memberSettings', ['type' => 'member', 'credit' => false])->assertHasNoActionErrors()
        ->assertSee('No credit');
    expect(Membership::sole())->type->toBe('member')->credit->toBeFalse()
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
