<?php

use App\Counter\AddMenuItem;
use App\Counter\CancelPaidBill;
use App\Counter\CounterException;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Credit\Balance;
use App\Credit\CreditRefused;
use App\Credit\Customers;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;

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

function approve(Customer $customer, int $rupees = 2000): void
{
    CreditAccount::updateOrCreate(
        ['club_id' => test()->club->id, 'customer_id' => $customer->id],
        ['active' => true, 'limit_paise' => $rupees * 100],
    );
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

it('puts a bill on an approved customer\'s account', function () {
    approve($this->ravi);
    $bill = app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff);

    expect($bill->status)->toBe(Bill::PAID)
        ->and($bill->invoice_number)->not->toBeNull()
        ->and(CreditEntry::sole())->type->toBe('charge')->amount_paise->toBe(50000)->bill_id->toBe($bill->id)
        ->and(Balance::of($this->club, $this->ravi))->toBe(50000);
});

it('splits a bill between cash and credit', function () {
    approve($this->ravi);
    app(PayBill::class)->handle(openBill($this->ravi), ['cash' => 20000, 'credit' => 30000], $this->staff);

    expect(Balance::of($this->club, $this->ravi))->toBe(30000);
});

it('refuses without a number, without approval, and over the limit', function () {
    $pay = fn (Bill $bill) => refusal(fn () => app(PayBill::class)->handle($bill, ['credit' => 50000], $this->staff));

    $anonymous = openBill();
    expect($pay($anonymous))->toBe("Add the customer's mobile number to use credit.");

    $bill = openBill($this->ravi);
    expect($pay($bill))->toBe("Ravi isn't approved for credit.");

    approve($this->ravi, 300);
    expect($pay($bill))->toBe("That's over Ravi's limit. ₹300 of ₹300 left.")
        ->and($bill->fresh())->status->toBe(Bill::OPEN)->invoice_number->toBeNull()
        ->and($bill->payments()->count())->toBe(0)
        ->and(CreditEntry::count())->toBe(0);
});

it('refuses the second bill that would pass the limit', function () {
    approve($this->ravi, 600);
    app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff);

    expect(fn () => app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff))
        ->toThrow(CreditRefused::class, '₹100 of ₹600 left.');
});

it('lets the owner override, and logs it', function () {
    app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->owner, override: true);

    expect(Balance::of($this->club, $this->ravi))->toBe(50000)
        ->and(Activity::where('action', 'credit.override')->sole()->user_id)->toBe($this->owner->id);
});

it('doesn\'t let staff override', function () {
    expect(fn () => app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff, override: true))
        ->toThrow(CreditRefused::class, 'Only the owner can allow this.');
});

it('takes the credit back off when the bill is cancelled', function () {
    approve($this->ravi);
    $bill = app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff);
    app(CancelPaidBill::class)->handle($bill, 'Wrong table', $this->owner);

    expect(CreditEntry::where('type', 'cancel')->sole()->amount_paise)->toBe(-50000)
        ->and(Balance::of($this->club, $this->ravi))->toBe(0);
});

it('shows the club owes them when a repaid credit bill is cancelled', function () {
    approve($this->ravi);
    $bill = app(PayBill::class)->handle(openBill($this->ravi), ['credit' => 50000], $this->staff);
    CreditEntry::create(['club_id' => $this->club->id, 'customer_id' => $this->ravi->id, 'type' => 'repayment', 'amount_paise' => -50000, 'method' => 'cash', 'source' => 'counter']);
    app(CancelPaidBill::class)->handle($bill, 'Wrong table', $this->owner);

    expect(Balance::of($this->club, $this->ravi))->toBe(-50000)
        ->and(app(Customers::class)->summary($this->club, $this->ravi))->toContain('club owes ₹500');
});
