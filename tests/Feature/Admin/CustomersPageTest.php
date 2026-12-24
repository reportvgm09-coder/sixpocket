<?php

use App\Counter\CashDrawer;
use App\Credit\Balance;
use App\Credit\Customers;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Activity;
use App\Models\Club;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\Customer;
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
    CreditAccount::create(['club_id' => $this->club->id, 'customer_id' => $this->meera->id, 'active' => true, 'limit_paise' => 100000]);

    Livewire::test(ListCustomers::class)
        ->assertCanSeeTableRecords([$this->ravi, $this->meera])
        ->assertSee('₹500')
        ->filterTable('owes')
        ->assertCanSeeTableRecords([$this->ravi])->assertCanNotSeeTableRecords([$this->meera])
        ->resetTableFilters()
        ->filterTable('approved')
        ->assertCanSeeTableRecords([$this->meera])->assertCanNotSeeTableRecords([$this->ravi]);
});

it('allows credit up to a limit, and logs it', function () {
    viewing($this->ravi)->callAction('creditLimit', ['active' => true, 'rupees' => 2000])->assertHasNoActionErrors();

    expect(CreditAccount::sole())->active->toBeTrue()->limit_paise->toBe(200000)->customer_id->toBe($this->ravi->id)
        ->and(Activity::where('action', 'credit.limit_set')->sole()->user_id)->toBe($this->owner->id);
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
    viewing($this->ravi)->callAction('creditLimit', ['active' => true, 'rupees' => 2000]);

    expect(Activity::where('action', 'credit.limit_set')->sole()->details())
        ->toContain('limit: ₹2,000')->not->toContain('200000');
});
