<?php

use App\Counter\CounterException;
use App\Credit\Customers;
use App\Credit\RemoveCustomerDetails;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\Customer;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2025-06-01 12:00'));
    $this->club = readyClub();
});

function known(string $phone, int $paise = 0): Customer
{
    $customer = app(Customers::class)->forPhone($phone, 'Ravi');
    if ($paise !== 0) {
        CreditEntry::create([
            'club_id' => test()->club->id, 'customer_id' => $customer->id,
            'type' => $paise > 0 ? 'charge' : 'refund', 'amount_paise' => $paise, 'source' => 'counter',
        ]);
    }

    return $customer;
}

it('keeps someone while money is owed either way, or they paid a bill this year', function () {
    $owes = known('9800000001', 5000);
    $owed = known('9800000002', 100);
    CreditEntry::where('customer_id', $owed->id)->update(['amount_paise' => -100]);
    $visitor = known('9800000003');
    $idle = known('9800000004');
    Carbon::setTestNow(ist('2026-05-01 12:00'));
    paidBill()->update(['customer_id' => $visitor->id]);

    Carbon::setTestNow(ist('2026-12-10 12:00'));
    $this->artisan('customers:prune')->assertSuccessful();

    expect($owes->fresh()->phone)->not->toBeNull()
        ->and($owed->fresh()->phone)->not->toBeNull()
        ->and($visitor->fresh()->phone)->not->toBeNull()
        ->and($idle->fresh())->name->toBe('Removed')->phone->toBeNull();
});

it('refuses to delete details while money is owed, and keeps the entries after', function () {
    $customer = known('9800000001', 5000);
    CreditAccount::create(['club_id' => $this->club->id, 'customer_id' => $customer->id, 'active' => true, 'limit_paise' => 100000]);
    $remove = app(RemoveCustomerDetails::class);

    expect(fn () => $remove->handle($customer, null))
        ->toThrow(CounterException::class, "Settle what's owed before deleting their details.");

    CreditEntry::create(['club_id' => $this->club->id, 'customer_id' => $customer->id, 'type' => 'repayment', 'amount_paise' => -5000, 'source' => 'counter']);
    $remove->handle($customer, null);

    expect($customer->fresh())->name->toBe('Removed')->phone->toBeNull()
        ->and(CreditAccount::sole())->active->toBeFalse()->limit_paise->toBe(0)
        ->and(CreditEntry::where('customer_id', $customer->id)->count())->toBe(2);
});

it('tells people about numbers taken at the counter and money owed', function () {
    $this->get(route('privacy'))->assertOk()
        ->assertSee('at the counter')
        ->assertSee('what you owe')
        ->assertSee('While money is owed');
});

it('leaves the cleanup to the website: the club PC keeps only 90 days, so it can\'t tell who is idle', function () {
    $regular = known('9800000009');
    Carbon::setTestNow(ist('2026-12-10 12:00'));

    config(['sixpocket.mode' => 'hub']);
    $this->artisan('customers:prune')->assertSuccessful();

    expect($regular->fresh())->name->toBe('Ravi')->phone->not->toBeNull();
});
