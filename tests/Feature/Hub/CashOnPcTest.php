<?php

use App\Counter\AddMenuItem;
use App\Counter\CountCash;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\PayOutCash;
use App\Counter\UndoPayOut;
use App\Hub\HubTransport;
use App\Models\CashCount;
use App\Models\Club;
use App\Models\Expense;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Support\DeadTransport;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->staff = pairedPc(new InProcessTransport);
    $this->tea = onCloud(fn () => menuItem(Club::current(), 'Pot of tea', 300));
    syncPc();
});

/**
 * A ₹300 pot of tea paid in cash on the PC.
 */
function teaPaidOnPc(int $staffId, int $teaId): void
{
    onHub(function () use ($staffId, $teaId) {
        $staff = User::find($staffId);
        $bill = app(OpenCafeBill::class)->handle(Club::current(), $staff);
        app(AddMenuItem::class)->handle($bill, MenuItem::find($teaId), $staff);
        app(PayBill::class)->handle($bill->fresh(), ['cash' => 30000], $staff);
    });
}

it('pays out and counts while offline, and sends both up with their figures intact', function () {
    app()->instance(HubTransport::class, new DeadTransport);

    teaPaidOnPc($this->staff->id, $this->tea->id);
    onHub(function () {
        $staff = User::find($this->staff->id);
        app(PayOutCash::class)->handle(Club::current(), 3500, category('Café supplies')->id, 'Milk', $staff);
        $this->travel(1)->minutes();
        app(CountCash::class)->handle(Club::current(), 26000, 20000, null, $staff, now());
    });
    syncPc();
    expect(onCloud(fn () => CashCount::count()))->toBe(0);

    app()->instance(HubTransport::class, new InProcessTransport);
    syncPc();

    // a later bill on the PC, sent up too
    $this->travel(5)->minutes();
    teaPaidOnPc($this->staff->id, $this->tea->id);
    syncPc();

    $count = onCloud(fn () => CashCount::first());
    expect($count)->float_paise->toBe(0)->cash_in_paise->toBe(30000)->paid_out_paise->toBe(3500)
        ->expected_paise->toBe(26500)->counted_paise->toBe(26000)->left_paise->toBe(20000)
        ->counted_by->toBe($this->staff->id)
        ->and(onCloud(fn () => Expense::where('source', 'counter')->value('note')))->toBe('Milk');
});

it('takes an undone paid-out off the website too', function () {
    $paidOut = onHub(fn () => app(PayOutCash::class)->handle(Club::current(), 3500, category('Café supplies')->id, 'Milk', User::find($this->staff->id)));
    syncPc();
    expect(onCloud(fn () => Expense::find($paidOut->id)))->not->toBeNull();

    onHub(fn () => app(UndoPayOut::class)->handle(Expense::find($paidOut->id), User::find($this->staff->id), now()));
    syncPc();

    expect(onCloud(fn () => Expense::find($paidOut->id)))->toBeNull();
});

it('keeps the latest count when clearing old ones off the PC', function () {
    onHub(function () {
        $staff = User::find($this->staff->id);
        app(CountCash::class)->handle(Club::current(), 0, 0, null, $staff, ist('2026-08-01 23:00'));
        app(CountCash::class)->handle(Club::current(), 0, 0, null, $staff, ist('2026-08-02 23:00'));
    });
    syncPc();

    onHub(fn () => $this->artisan('sixpocket:hub-prune')->assertSuccessful()->run());

    expect(onHub(fn () => CashCount::pluck('counted_at')->map->format('Y-m-d')->all()))->toBe(['2026-08-02']);
});
