<?php

use App\Counter\AddMenuItem;
use App\Counter\CancelPaidBill;
use App\Counter\CashDrawer;
use App\Counter\CounterException;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Hub\HubTransport;
use App\Livewire\Counter;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\Club;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\DeadTransport;
use Tests\Support\InProcessTransport;

beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

it('lets the owner cancel a paid bill, which keeps its number', function () {
    $bill = paidBill();
    $number = $bill->invoice_number;
    $owner = owner();

    Livewire::actingAs($owner)->test(Counter::class)
        ->call('openBill', $bill->id)
        ->assertSee('Cancel bill')
        ->set('cancelBillReason', 'Charged the wrong table')
        ->call('cancelPaidBill')
        ->assertDispatched('toast', kind: 'ok', text: 'Bill cancelled. If you gave money back, record it with Pay out cash.');

    expect($bill->fresh())->status->toBe(Bill::CANCELLED)->invoice_number->toBe($number)
        ->cancelled_by->toBe($owner->id)->cancel_reason->toBe('Charged the wrong table')
        ->and($bill->fresh()->cancelled_at->format('H:i'))->toBe(now()->format('H:i'))
        ->and(Activity::where('action', 'bill.cancelled')->first()->data)->toBe(['reason' => 'Charged the wrong table']);
});

it('needs a reason', function () {
    $bill = paidBill();

    expect(fn () => app(CancelPaidBill::class)->handle($bill, ' no', owner()))
        ->toThrow(CounterException::class, 'Say why the bill is cancelled.');
    expect($bill->fresh()->status)->toBe(Bill::PAID);
});

it('cancels only a paid bill, once', function () {
    $owner = owner();
    $bill = paidBill();
    app(CancelPaidBill::class)->handle($bill, 'Charged the wrong table', $owner);

    expect(fn () => app(CancelPaidBill::class)->handle($bill->fresh(), 'Again', $owner))
        ->toThrow(CounterException::class, 'Only a paid bill can be cancelled.');
});

it('hides Cancel bill from staff and refuses them', function () {
    $bill = paidBill();
    $staff = User::factory()->staff(Club::current())->create();

    Livewire::actingAs($staff)->test(Counter::class)
        ->call('openBill', $bill->id)
        ->assertDontSee('Cancel bill');

    expect(fn () => app(CancelPaidBill::class)->handle($bill, 'Charged the wrong table', $staff))
        ->toThrow(CounterException::class, 'Only the owner can cancel a paid bill.');

    Livewire::actingAs($staff)->test(Counter::class)
        ->call('openBill', $bill->id)
        ->set('cancelBillReason', 'Charged the wrong table')
        ->call('cancelPaidBill')
        ->assertDispatched('toast', kind: 'error', text: 'Only the owner can cancel a paid bill.');
    expect($bill->fresh()->status)->toBe(Bill::PAID);
});

it('lists today’s paid bills for the owner only', function () {
    $bill = paidBill();
    $staff = User::factory()->staff(Club::current())->create();

    Livewire::actingAs(owner())->test(Counter::class)
        ->call('openBills')
        ->assertSee('Paid today')
        ->assertSee($bill->invoice_number);

    Livewire::actingAs($staff)->test(Counter::class)
        ->call('openBills')
        ->assertDontSee('Paid today')
        ->assertDontSee($bill->invoice_number);
});

it('counts only open bills on the badge', function () {
    $bill = paidBill();
    app(CancelPaidBill::class)->handle($bill, 'Charged the wrong table', owner());

    Livewire::actingAs(User::factory()->staff(Club::current())->create())->test(Counter::class)
        ->assertViewHas('waiting', 0);
});

it('shows a cancelled invoice as cancelled', function () {
    $bill = paidBill();
    app(CancelPaidBill::class)->handle($bill, 'Charged the wrong table', owner());

    $this->get(route('invoice', $bill->access_token, absolute: false))
        ->assertOk()
        ->assertSee('Cancelled')
        ->assertSee($bill->invoice_number)
        ->assertDontSee('Charged the wrong table');
});

it('keeps a cancelled bill’s cash in the drawer', function () {
    $bill = paidBill();
    app(CancelPaidBill::class)->handle($bill, 'Charged the wrong table', owner());

    expect(CashDrawer::now(Club::current(), now())['expected_paise'])->toBe(50000);
});

it('cancels on the PC offline and sends it up', function () {
    useHubDatabase();
    $staff = pairedPc(new InProcessTransport);
    $owner = onCloud(fn () => User::factory()->owner(Club::current())->create());
    $tea = onCloud(fn () => menuItem(Club::current(), 'Pot of tea', 300));
    copyDownToHub();

    // a bill paid on the PC by a login the website knows
    $bill = onHub(function () use ($staff, $tea) {
        $bill = app(OpenCafeBill::class)->handle(Club::current(), User::find($staff->id));
        app(AddMenuItem::class)->handle($bill, MenuItem::find($tea->id), User::find($staff->id));

        return app(PayBill::class)->handle($bill->fresh(), ['cash' => 30000], User::find($staff->id));
    });
    syncPc();
    expect(onCloud(fn () => Bill::find($bill->id)?->status))->toBe(Bill::PAID);

    app()->instance(HubTransport::class, new DeadTransport);
    onHub(fn () => app(CancelPaidBill::class)->handle(Bill::find($bill->id), 'Charged the wrong table', User::find($owner->id)));
    syncPc();
    expect(onCloud(fn () => Bill::find($bill->id)->status))->toBe(Bill::PAID);

    app()->instance(HubTransport::class, new InProcessTransport);
    syncPc();
    expect(onCloud(fn () => Bill::find($bill->id)))->status->toBe(Bill::CANCELLED)->cancelled_by->toBe($owner->id);
});
