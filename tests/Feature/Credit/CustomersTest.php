<?php

use App\Counter\CounterException;
use App\Credit\Balance;
use App\Credit\Customers;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Customer;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
});

function entry($club, $customer, int $paise, string $type = CreditEntry::CHARGE): CreditEntry
{
    return CreditEntry::create([
        'club_id' => $club->id, 'customer_id' => $customer->id, 'type' => $type,
        'amount_paise' => $paise, 'source' => CreditEntry::COUNTER,
    ]);
}

it('treats one number typed three ways as one customer', function () {
    $customers = app(Customers::class);
    $a = $customers->forPhone('09876543210', 'Ravi');
    $b = $customers->forPhone('+91 98765 43210');
    $c = $customers->forPhone('98765-43210');

    expect([$b->id, $c->id])->toBe([$a->id, $a->id])
        ->and(Customer::count())->toBe(1)
        ->and($a->phone)->toBe('+919876543210')
        ->and($a->uid)->toHaveLength(26);
});

it('refuses a number that isn\'t 10 digits', function () {
    app(Customers::class)->forPhone('12345');
})->throws(CounterException::class, 'Enter a 10-digit mobile number.');

it('keeps the name already known when none is typed, and shows the number when there is none', function () {
    $customers = app(Customers::class);
    $unnamed = $customers->forPhone('9876500000');
    expect($unnamed->displayName())->toBe('+91 98765 00000');

    $customers->forPhone('9876500000', 'Meera');
    expect($customers->forPhone('9876500000', '  ')->displayName())->toBe('Meera');
});

it('sums a balance per club', function () {
    $customer = app(Customers::class)->forPhone('9876543210', 'Ravi');
    entry($this->club, $customer, 50000);
    entry($this->club, $customer, -20000, CreditEntry::REPAYMENT);
    $other = Club::factory()->create();
    entry($other, $customer, 99900);

    expect(Balance::of($this->club, $customer))->toBe(30000)
        ->and(Balance::owing($this->club)->all())->toBe([$customer->id => 30000]);
});

it('describes a customer in one line', function () {
    $customers = app(Customers::class);
    $customer = $customers->forPhone('9800000001', 'Amit');
    expect($customers->summary($this->club, $customer))->toBe('New customer');

    foreach ([1, 2] as $i) {
        paidBill(station("Snooker {$i}"))->update(['customer_id' => $customer->id]);
    }
    $customer->update(['no_shows' => 1]);
    entry($this->club, $customer, 45000);
    expect($customers->summary($this->club, $customer->fresh()))->toBe('2 visits · owes ₹450 · 1 no-show');

    entry($this->club, $customer, -50000, CreditEntry::REFUND);
    expect($customers->summary($this->club, $customer->fresh()))->toContain('club owes ₹50');

    config(['sixpocket.mode' => 'hub']);
    expect($customers->summary($this->club, $customer->fresh()))->toStartWith('2 visits (90 days)');
});
