<?php

use App\Counter\CashDrawer;
use App\Counter\CountCash;
use App\Counter\CounterException;
use App\Credit\Balance;
use App\Credit\Customers;
use App\Credit\Refund;
use App\Credit\TakeRepayment;
use App\Credit\UndoRepayment;
use App\Credit\WriteOff;
use App\Models\Activity;
use App\Models\CreditEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->owner = User::factory()->owner($this->club)->create();
    $this->ravi = app(Customers::class)->forPhone('9876543210', 'Ravi');
    owes($this->ravi, 50000);
});

function owes($customer, int $paise): void
{
    CreditEntry::create([
        'club_id' => test()->club->id, 'customer_id' => $customer->id,
        'type' => $paise > 0 ? 'charge' : 'refund', 'amount_paise' => $paise, 'source' => 'counter',
    ]);
}

function repay(int $paise, string $method = 'cash', ?string $token = null, string $source = 'counter'): CreditEntry
{
    return app(TakeRepayment::class)->handle(test()->club, test()->ravi, $paise, $method, test()->staff, $source, $token);
}

it('lowers the balance and adds cash to the drawer', function () {
    $entry = repay(20000);
    repay(5000, 'upi');
    repay(5000, 'cash', source: 'panel');

    expect($entry)->type->toBe('repayment')->amount_paise->toBe(-20000)->method->toBe('cash')
        ->and(Balance::of($this->club, $this->ravi))->toBe(20000)
        ->and(CashDrawer::now($this->club, now()))->repaid_paise->toBe(20000)->expected_paise->toBe(20000)
        ->and(Activity::where('action', 'credit.repaid')->count())->toBe(3);
});

it('records a repeated Take payment once', function () {
    $token = strtolower((string) Str::ulid());
    $first = repay(20000, token: $token);
    $again = repay(20000, token: $token);

    expect($again->id)->toBe($first->id)
        ->and(Balance::of($this->club, $this->ravi))->toBe(30000);
});

it('refuses more than is owed, nothing, and a wrong method', function () {
    expect(fn () => repay(60000))->toThrow(CounterException::class, 'They owe ₹500. Take that much or less.')
        ->and(fn () => repay(0))->toThrow(CounterException::class, 'Enter the amount in rupees.')
        ->and(fn () => repay(-100))->toThrow(CounterException::class, 'Enter the amount in rupees.')
        ->and(fn () => repay(1000, 'credit'))->toThrow(CounterException::class, 'Pay by cash, UPI or card.');

    repay(50000);
    expect(fn () => repay(100))->toThrow(CounterException::class, "They don't owe anything.");
});

it('undoes a repayment within 10 minutes by the same login only', function () {
    $entry = repay(20000);

    expect(fn () => app(UndoRepayment::class)->handle($entry, $this->owner, now()))
        ->toThrow(CounterException::class, 'Only a repayment you took in the last 10 minutes can be undone.')
        ->and(fn () => app(UndoRepayment::class)->handle($entry, $this->staff, now()->addMinutes(11)))
        ->toThrow(CounterException::class);

    app(UndoRepayment::class)->handle($entry, $this->staff, now()->addMinutes(9));

    expect(Balance::of($this->club, $this->ravi))->toBe(50000)
        ->and(Activity::where('action', 'credit.repayment_undone')->count())->toBe(1);
});

it('doesn\'t undo a cash repayment once a cash count has it', function () {
    $entry = repay(20000);
    app(CountCash::class)->handle($this->club, 20000, 20000, null, $this->staff, now()->addMinute());

    expect(fn () => app(UndoRepayment::class)->handle($entry, $this->staff, now()->addMinutes(2)))
        ->toThrow(CounterException::class, 'This repayment is already in a cash count.');
});

it('writes off and refunds, owner only, within the balance', function () {
    $writeOff = app(WriteOff::class);

    expect(fn () => $writeOff->handle($this->club, $this->ravi, 10000, 'Moved away', $this->staff))
        ->toThrow(CounterException::class, 'Only the owner can write off a debt.')
        ->and(fn () => $writeOff->handle($this->club, $this->ravi, 10000, ' ', $this->owner))
        ->toThrow(CounterException::class, "Say why it's written off.")
        ->and(fn () => $writeOff->handle($this->club, $this->ravi, 60000, 'Moved away', $this->owner))
        ->toThrow(CounterException::class);

    $writeOff->handle($this->club, $this->ravi, 50000, 'Moved away', $this->owner);
    expect(Balance::of($this->club, $this->ravi))->toBe(0);

    owes($this->ravi, -30000);
    $refund = app(Refund::class);
    expect(fn () => $refund->handle($this->club, $this->ravi, 40000, $this->owner))->toThrow(CounterException::class)
        ->and(fn () => $refund->handle($this->club, $this->ravi, 30000, $this->staff))->toThrow(CounterException::class);
    $refund->handle($this->club, $this->ravi, 30000, $this->owner);

    expect(Balance::of($this->club, $this->ravi))->toBe(0);
});

it('keeps repayments in the cash count', function () {
    repay(20000);
    $count = app(CountCash::class)->handle($this->club, 20000, 0, null, $this->staff, now()->addMinute());

    expect($count)->repayments_paise->toBe(20000)->expected_paise->toBe(20000);
});
