<?php

use App\Counter\AddMenuItem;
use App\Counter\CancelPaidBill;
use App\Counter\CounterException;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Credit\Balance;
use App\Credit\Customers;
use App\Credit\TakeRepayment;
use App\Members\EndMembership;
use App\Members\MakeMember;
use App\Models\Bill;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->owner = User::factory()->owner($this->club)->create();
    $this->ravi = app(Customers::class)->forPhone('9876543210', 'Ravi');
});

/** An open ₹500 café bill, for the customer when one is given. */
function openBill(?Customer $customer = null, int $rupees = 500): Bill
{
    $staff = test()->staff;
    $bill = app(OpenCafeBill::class)->handle(test()->club, $staff);
    app(AddMenuItem::class)->handle($bill, menuItem(test()->club, "Platter {$rupees}", $rupees), $staff);
    $bill->update(['customer_id' => $customer?->id]);

    return $bill->fresh();
}

function refusal(Closure $pay): string
{
    try {
        $pay();
    } catch (CounterException $e) {
        return $e->getMessage();
    }

    return 'not refused';
}

it('puts a bill on a member\'s account', function () {
    letPlayOnCredit($this->ravi);
    $bill = app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff);

    expect($bill->status)->toBe(Bill::PAID)
        ->and($bill->invoice_number)->not->toBeNull()
        ->and(CreditEntry::sole())->type->toBe('charge')->amount_paise->toBe(50000)->bill_id->toBe($bill->id)
        ->and(Balance::of($this->club, $this->ravi))->toBe(50000);
});

it('splits a bill between cash and credit', function () {
    letPlayOnCredit($this->ravi);
    app(PayBill::class)->handle(openBill($this->ravi), ['cash' => 20000, 'credit' => 30000], $this->staff);

    expect(Balance::of($this->club, $this->ravi))->toBe(30000);
});

it('refuses without a number, for a guest, with credit off, and over the limit', function () {
    foreach ([$this->staff, $this->owner] as $by) {
        expect(refusal(fn () => app(PayBill::class)->handle(openBill(), ['credit' => 50000], $by)))
            ->toBe("Add the customer's mobile number to use credit.");
    }

    $bill = openBill($this->ravi);
    $pay = fn (User $by) => refusal(fn () => app(PayBill::class)->handle($bill, ['credit' => 50000], $by));
    expect($pay($this->staff))->toBe('Make them a member first.')->and($pay($this->owner))->toBe('Make them a member first.');

    letPlayOnCredit($this->ravi, 300)->update(['credit' => false]);
    expect($pay($this->staff))->toBe("Credit isn't switched on for Ravi.")->and($pay($this->owner))->toBe("Credit isn't switched on for Ravi.");

    letPlayOnCredit($this->ravi, 300);
    expect($pay($this->owner))->toBe("That's over the club's credit limit. ₹300 of ₹300 left.")
        ->and($bill->fresh())->status->toBe(Bill::OPEN)->invoice_number->toBeNull()
        ->and($bill->payments()->count())->toBe(0)
        ->and(CreditEntry::count())->toBe(0);
});

it('refuses someone whose membership ended, and keeps what they owe', function () {
    letPlayOnCredit($this->ravi);
    app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff);
    app(EndMembership::class)->handle($this->club, $this->ravi, $this->owner);

    expect(refusal(fn () => app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff)))->toBe('Make them a member first.')
        ->and(Balance::of($this->club, $this->ravi))->toBe(50000);

    app(MakeMember::class)->handle($this->club, $this->ravi, $this->staff);
    expect($this->ravi->fresh()->hasCredit($this->club->id))->toBeFalse();

    app(TakeRepayment::class)->handle($this->club, $this->ravi, 50000, 'cash', $this->staff);
    expect(Balance::of($this->club, $this->ravi))->toBe(0);
});

it('refuses the second bill that would pass the limit', function () {
    letPlayOnCredit($this->ravi, 600);
    app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff);

    expect(fn () => app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff))
        ->toThrow(CounterException::class, '₹100 of ₹600 left.');
});

it('takes the credit back off when the bill is cancelled', function () {
    letPlayOnCredit($this->ravi);
    $bill = app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff);
    app(CancelPaidBill::class)->handle($bill, 'Wrong table', $this->owner);

    expect(CreditEntry::where('type', 'cancel')->sole()->amount_paise)->toBe(-50000)
        ->and(Balance::of($this->club, $this->ravi))->toBe(0);
});

it('shows the club owes them when a repaid credit bill is cancelled', function () {
    letPlayOnCredit($this->ravi);
    $bill = app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff);
    CreditEntry::create(['club_id' => $this->club->id, 'customer_id' => $this->ravi->id, 'type' => 'repayment', 'amount_paise' => -50000, 'method' => 'cash', 'source' => 'counter']);
    app(CancelPaidBill::class)->handle($bill, 'Wrong table', $this->owner);

    expect(Balance::of($this->club, $this->ravi))->toBe(-50000)
        ->and(app(Customers::class)->summary($this->club, $this->ravi))->toContain('club owes ₹500');
});

it('reads the balance with a lock, so two bills paid at once can\'t pass the limit', function () {
    letPlayOnCredit($this->ravi);
    $bill = openBill($this->ravi);
    DB::enableQueryLog();
    app(PayBill::class)->handle($bill, ['credit' => 50000], $this->staff);

    $balance = collect(DB::getQueryLog())->pluck('query')->first(fn (string $sql) => str_contains($sql, 'credit_entries') && str_contains($sql, 'sum('));
    expect($balance)->toContain('for update');
})->skip(fn () => DB::getDriverName() === 'sqlite', 'SQLite lets one writer in at a time.');
