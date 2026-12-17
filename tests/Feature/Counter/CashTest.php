<?php

use App\Counter\CashDrawer;
use App\Counter\CountCash;
use App\Counter\CounterException;
use App\Counter\PayOutCash;
use App\Counter\UndoPayOut;
use App\Livewire\Counter;
use App\Models\Activity;
use App\Models\CashCount;
use App\Models\Club;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->staff = User::factory()->staff(readyClub())->create(['name' => 'Ravi']);
});

/**
 * A count at 4 PM leaving ₹2,000, then a ₹500 bill paid ₹300 cash + ₹200 UPI
 * and ₹35 paid out for milk.
 */
function drawerAfterAnEvening(User $staff): void
{
    app(CountCash::class)->handle(Club::current(), 250000, 200000, null, $staff, ist('2026-12-10 16:00'));
    Carbon::setTestNow(ist('2026-12-10 18:00'));
    paidBill(payments: ['cash' => 30000, 'upi' => 20000]);
    app(PayOutCash::class)->handle(Club::current(), 3500, category('Café supplies')->id, 'Milk', $staff);
}

it('works out the cash that should be in the drawer', function () {
    drawerAfterAnEvening($this->staff);

    $drawer = CashDrawer::now(Club::current(), now());

    expect($drawer['since']->format('Y-m-d H:i'))->toBe('2026-12-10 16:00')
        ->and($drawer)->float_paise->toBe(200000)->cash_in_paise->toBe(30000)
        ->paid_out_paise->toBe(3500)->expected_paise->toBe(226500)
        ->and($drawer['paid_outs']->pluck('note')->all())->toBe(['Milk']);
});

it('counts the cash and keeps the figures it was counted against', function () {
    drawerAfterAnEvening($this->staff);

    Livewire::actingAs($this->staff)->test(Counter::class)
        ->call('openCash')
        ->set('cashStep', 'count')
        ->set('countedRupees', '2225')
        ->set('leftRupees', '2000')
        ->call('countCash')
        ->assertDispatched('toast', kind: 'ok', text: 'Counted ₹2,225. ₹40 short.');

    $count = CashCount::latest('counted_at')->first();
    expect($count->since_at->format('H:i'))->toBe('16:00')
        ->and($count)->float_paise->toBe(200000)->cash_in_paise->toBe(30000)->paid_out_paise->toBe(3500)
        ->expected_paise->toBe(226500)->counted_paise->toBe(222500)->left_paise->toBe(200000)
        ->counted_by->toBe($this->staff->id)
        ->and($count->differencePaise())->toBe(-4000)
        ->and(Activity::where('action', 'cash.counted')->exists())->toBeTrue();

    // the next period starts from the ₹2,000 left
    expect(CashDrawer::now(Club::current(), now()))->float_paise->toBe(200000)->cash_in_paise->toBe(0)->expected_paise->toBe(200000);
});

it('says when the count is over or matches', function () {
    drawerAfterAnEvening($this->staff);

    $counter = Livewire::actingAs($this->staff)->test(Counter::class)->call('openCash')->set('cashStep', 'count');
    $counter->set('countedRupees', '2275')->set('leftRupees', '2000')->call('countCash')
        ->assertDispatched('toast', kind: 'ok', text: 'Counted ₹2,275. ₹10 over.');

    $this->travel(1)->minutes();
    $counter->set('cashStep', 'count')->set('countedRupees', '2000')->set('leftRupees', '2000')->call('countCash')
        ->assertDispatched('toast', kind: 'ok', text: 'Counted ₹2,000. Matches.');
});

it('starts from nothing before the first count', function () {
    paidBill();

    $drawer = CashDrawer::now(Club::current(), now());

    expect($drawer['since'])->toBeNull()
        ->and($drawer)->float_paise->toBe(0)->cash_in_paise->toBe(50000)->expected_paise->toBe(50000);
});

it('won’t leave more in the drawer than was counted', function () {
    expect(fn () => app(CountCash::class)->handle(Club::current(), 100000, 150000, null, $this->staff, now()))
        ->toThrow(CounterException::class, 'The cash left in the drawer can’t be more than you counted.');
    expect(CashCount::count())->toBe(0);
});

it('records a paid-out as a cash expense on the club’s business day', function () {
    Carbon::setTestNow(ist('2026-12-11 00:30'));

    $paidOut = app(PayOutCash::class)->handle(Club::current(), 3500, category('Café supplies')->id, '  Milk  ', $this->staff);

    expect($paidOut)->method->toBe('cash')->source->toBe('counter')->note->toBe('Milk')
        ->recorded_by->toBe($this->staff->id)
        ->and($paidOut->spent_on->format('Y-m-d'))->toBe('2026-12-10')
        ->and(Activity::where('action', 'cash.paid_out')->exists())->toBeTrue();
});

it('undoes a paid-out only by the same login within 10 minutes', function () {
    $other = User::factory()->staff(Club::current())->create();
    $first = app(PayOutCash::class)->handle(Club::current(), 3500, category('Café supplies')->id, 'Milk', $this->staff);
    $second = app(PayOutCash::class)->handle(Club::current(), 5000, category('Cleaning')->id, 'Phenyl', $this->staff);

    $this->travel(9)->minutes();
    expect(fn () => app(UndoPayOut::class)->handle($first, $other, now()))
        ->toThrow(CounterException::class, 'Only a paid-out you recorded in the last 10 minutes can be undone.');
    app(UndoPayOut::class)->handle($first, $this->staff, now());
    expect(Expense::find($first->id))->toBeNull();

    $this->travel(2)->minutes();
    expect(fn () => app(UndoPayOut::class)->handle($second, $this->staff, now()))
        ->toThrow(CounterException::class, 'Only a paid-out you recorded in the last 10 minutes can be undone.');
    expect(Expense::find($second->id))->not->toBeNull();
});

it('won’t undo a paid-out that a cash count has already taken in', function () {
    $paidOut = app(PayOutCash::class)->handle(Club::current(), 3500, category('Café supplies')->id, 'Milk', $this->staff);
    $this->travel(2)->minutes();
    app(CountCash::class)->handle(Club::current(), 0, 0, null, $this->staff, now());

    expect(fn () => app(UndoPayOut::class)->handle($paidOut, $this->staff, now()))
        ->toThrow(CounterException::class, 'This paid-out is already in a cash count.');
});

it('needs an amount and a note saying what the cash was for', function () {
    $counter = Livewire::actingAs($this->staff)->test(Counter::class)
        ->call('openCash')
        ->set('cashStep', 'payout')
        ->set('payOutCategory', category('Café supplies')->id);

    $counter->set('payOutRupees', '35')->set('payOutNote', '  ')->call('payOut')
        ->assertDispatched('toast', kind: 'error', text: 'Say what the cash was for.');
    $counter->set('payOutRupees', '0')->set('payOutNote', 'Milk')->call('payOut')
        ->assertDispatched('toast', kind: 'error', text: 'Enter the amount paid out in rupees.');
    expect(Expense::count())->toBe(0);

    $counter->set('payOutRupees', '35')->call('payOut')
        ->assertDispatched('toast', kind: 'ok', text: 'Paid out ₹35 · Milk.')
        ->assertSet('cashStep', null);
    expect(Expense::first())->amount_paise->toBe(3500);
});

it('won’t pay out under a hidden category', function () {
    category('Repairs')->update(['hidden' => true]);

    expect(fn () => app(PayOutCash::class)->handle(Club::current(), 3500, category('Repairs')->id, 'Fuse', $this->staff))
        ->toThrow(CounterException::class, 'Pick what the cash was for.');
});

it('shows the cash sheet with Pay out cash and Count the cash', function () {
    drawerAfterAnEvening($this->staff);

    Livewire::actingAs($this->staff)->test(Counter::class)
        ->call('openCash')
        ->assertSee('Cash in the drawer')
        ->assertSee('Since the 4:00 PM count')
        ->assertSee('₹2,265')
        ->assertSee('Milk')
        ->assertSee('Undo')
        ->assertSee('Pay out cash')
        ->assertSee('Count the cash');
});

it('undoes from the sheet', function () {
    $paidOut = app(PayOutCash::class)->handle(Club::current(), 3500, category('Café supplies')->id, 'Milk', $this->staff);

    Livewire::actingAs($this->staff)->test(Counter::class)
        ->call('openCash')
        ->call('undoPayOut', $paidOut->id)
        ->assertDispatched('toast', kind: 'ok', text: 'Paid-out undone.');

    expect(Expense::count())->toBe(0);
});
