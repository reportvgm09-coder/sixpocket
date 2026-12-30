<?php

use App\Billing\BillSummary;
use App\Billing\Discount;
use App\Counter\AddMenuItem;
use App\Counter\ApplyDiscount;
use App\Counter\CounterException;
use App\Counter\DiscardBill;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\RemoveOneItem;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    Carbon::setTestNow(Carbon::parse('2026-12-10 19:00', 'Asia/Kolkata'));
});

function cafeBill(?string $name = null): Bill
{
    return app(OpenCafeBill::class)->handle(test()->club, test()->staff, $name);
}

function add(Bill $bill, string $item, int $rupees, int $qty = 1): BillLine
{
    $menuItem = MenuItem::where('name', $item)->first() ?? menuItem(test()->club, $item, $rupees);

    return app(AddMenuItem::class)->handle($bill, $menuItem, test()->staff, $qty);
}

/** A stopped 72 minute snooker session (₹432) on its own bill. */
function snookerBill(): Bill
{
    $session = app(StartSession::class)->handle(station('Snooker 1'), test()->staff);
    test()->travel(72)->minutes();

    return app(StopSession::class)->handle($session, test()->staff);
}

function pay(Bill $bill, array $payments, ...$rest): Bill
{
    return app(PayBill::class)->handle($bill, $payments, test()->staff, ...$rest);
}

it('merges the same item into one line', function () {
    $bill = cafeBill();
    add($bill, 'Cold coffee', 90);
    add($bill, 'Cold coffee', 90);

    expect($bill->lines()->get()->map->only('description', 'qty', 'unit_paise', 'total_paise')->all())->toBe([
        ['description' => 'Cold coffee', 'qty' => 2, 'unit_paise' => 9000, 'total_paise' => 18000],
    ]);
});

it('keeps the price a line was added at when the menu price changes', function () {
    $bill = cafeBill();
    $line = add($bill, 'Cold coffee', 90);
    MenuItem::where('name', 'Cold coffee')->update(['price_paise' => 10000]);
    add($bill, 'Cold coffee', 100);

    expect($line->fresh()->only('qty', 'unit_paise'))->toBe(['qty' => 1, 'unit_paise' => 9000])
        ->and($bill->lines()->pluck('unit_paise')->all())->toBe([9000, 10000]);
});

it('refuses an item that is switched off', function () {
    $item = menuItem($this->club, 'Fries', 100, available: false);

    expect(fn () => app(AddMenuItem::class)->handle(cafeBill(), $item, $this->staff))
        ->toThrow(CounterException::class, 'Fries is not available right now.');
});

it('removes one of an item at a time', function () {
    $bill = cafeBill();
    $line = add($bill, 'Masala chai', 30, qty: 2);

    app(RemoveOneItem::class)->handle($line, $this->staff);
    expect($line->fresh()->only('qty', 'total_paise'))->toBe(['qty' => 1, 'total_paise' => 3000]);

    app(RemoveOneItem::class)->handle($line->fresh(), $this->staff);
    expect($bill->lines()->count())->toBe(0);
});

it('refuses to remove table time from a bill', function () {
    $bill = snookerBill();

    expect(fn () => app(RemoveOneItem::class)->handle($bill->lines->first(), $this->staff))
        ->toThrow(CounterException::class, 'Only café items can be removed.');
});

it('needs a reason for a discount', function () {
    $bill = cafeBill();

    expect(fn () => app(ApplyDiscount::class)->handle($bill, Discount::amount(1000), ' ', $this->staff))
        ->toThrow(CounterException::class, 'Give a reason for the discount.');

    app(ApplyDiscount::class)->handle($bill, Discount::percent(10), 'Regular', $this->staff);
    expect($bill->fresh()->only('discount_type', 'discount_value', 'discount_reason'))
        ->toBe(['discount_type' => 'percent', 'discount_value' => 10, 'discount_reason' => 'Regular']);

    app(ApplyDiscount::class)->handle($bill, null, null, $this->staff);
    expect($bill->fresh()->discount())->toBeNull();
});

it('marks a bill paid as a GST invoice', function () {
    $bill = snookerBill();
    add($bill, 'Club sandwich', 120);
    app(ApplyDiscount::class)->handle($bill, Discount::amount(5200), 'Birthday', $this->staff);

    $paid = pay($bill, ['cash' => 50000]);

    expect($paid->only('status', 'invoice_number', 'financial_year', 'subtotal_paise', 'discount_paise', 'round_off_paise', 'total_paise'))->toBe([
        'status' => 'paid', 'invoice_number' => 'SP1/2627/000001', 'financial_year' => '2627',
        'subtotal_paise' => 55200, 'discount_paise' => 5200, 'round_off_paise' => 0, 'total_paise' => 50000,
    ])->and($paid->paid_at->equalTo(now()))->toBeTrue()
        ->and($paid->closed_by)->toBe($this->staff->id)
        ->and($paid->lines->map->only('discount_share_paise', 'tax_rate_bp', 'hsn_sac', 'taxable_paise', 'cgst_paise', 'sgst_paise')->all())->toBe([
            ['discount_share_paise' => 4070, 'tax_rate_bp' => 1800, 'hsn_sac' => '999692', 'taxable_paise' => 33161, 'cgst_paise' => 2985, 'sgst_paise' => 2984],
            ['discount_share_paise' => 1130, 'tax_rate_bp' => 500, 'hsn_sac' => '996331', 'taxable_paise' => 10352, 'cgst_paise' => 259, 'sgst_paise' => 259],
        ])
        ->and(Payment::all()->map->only('method', 'amount_paise', 'user_id')->all())->toBe([
            ['method' => 'cash', 'amount_paise' => 50000, 'user_id' => $this->staff->id],
        ])
        ->and(Activity::where('action', 'bill.paid')->value('user_id'))->toBe($this->staff->id);
});

it('takes a split payment that adds up to the bill', function () {
    $bill = cafeBill();
    add($bill, 'Fries', 100, qty: 5);

    pay($bill, ['cash' => 30000, 'upi' => 20000]);

    expect(Payment::pluck('amount_paise', 'method')->all())->toBe(['cash' => 30000, 'upi' => 20000]);
});

it('refuses payments that do not add up to the bill', function () {
    $bill = cafeBill();
    add($bill, 'Fries', 100, qty: 5);

    expect(fn () => pay($bill, ['cash' => 25000, 'upi' => 20000]))
        ->toThrow(CounterException::class, 'Payments add up to ₹450, the bill is ₹500.')
        ->and($bill->fresh()->status)->toBe('open')
        ->and(Payment::count())->toBe(0);
});

it('refuses more than two ways to pay, or an unknown one', function () {
    $bill = cafeBill();
    add($bill, 'Fries', 100, qty: 3);

    expect(fn () => pay($bill, ['cash' => 10000, 'upi' => 10000, 'card' => 10000]))
        ->toThrow(CounterException::class, 'Use at most 2 ways to pay.')
        ->and(fn () => pay($bill, ['cheque' => 30000]))
        ->toThrow(CounterException::class, 'Pay by cash, UPI or card.');
});

it('refuses to pay a bill twice', function () {
    $bill = cafeBill();
    add($bill, 'Water', 20);
    pay($bill, ['cash' => 2000]);

    expect(fn () => pay($bill, ['cash' => 2000]))->toThrow(CounterException::class, 'This bill has already been paid: Cash, taken by ')
        ->and(Payment::count())->toBe(1)
        ->and(Bill::whereNotNull('invoice_number')->count())->toBe(1)
        ->and(DB::table('invoice_counters')->value('last_number'))->toBe(1);
});

it('refuses payment while the GSTIN is missing', function () {
    $this->club->update(['gstin' => null]);
    $bill = cafeBill();
    add($bill, 'Water', 20);

    expect(fn () => pay($bill, ['cash' => 2000]))->toThrow(CounterException::class, "Set the club's GST details first: GSTIN.")
        ->and($bill->fresh()->status)->toBe('open')
        ->and(Payment::count())->toBe(0)
        ->and(DB::table('invoice_counters')->count())->toBe(0);
});

it('refuses payment while a tax category has no rate', function () {
    $this->club->taxCategories()->where('name', 'Café food and drinks')->update(['rate_bp' => null]);
    $bill = cafeBill();
    add($bill, 'Water', 20);

    expect(fn () => pay($bill, ['cash' => 2000]))->toThrow(CounterException::class, 'Set a GST rate for Café food and drinks first.')
        ->and($bill->fresh()->invoice_number)->toBeNull()
        ->and($bill->lines()->whereNotNull('tax_rate_bp')->count())->toBe(0);
});

it('refuses payment while the table is still running', function () {
    $session = app(StartSession::class)->handle(station('Pool 2'), $this->staff);
    add($session->bill, 'Water', 20);

    expect(fn () => pay($session->bill, ['cash' => 2000]))
        ->toThrow(CounterException::class, 'Stop Pool 2 before taking payment.');
});

it('refuses to pay an empty bill', function () {
    expect(fn () => pay(cafeBill(), []))->toThrow(CounterException::class, 'This bill is empty.');
});

it('opens, fills and pays a café-only bill with a buyer GSTIN', function () {
    $bill = cafeBill('Table by the window');
    add($bill, 'Masala chai', 30, qty: 4);

    $paid = pay($bill, ['upi' => 12000], ' 27abcde1234f1z5 ', 'Acme Traders');

    expect($paid->only('customer_name', 'status', 'total_paise', 'buyer_gstin', 'buyer_name'))->toBe([
        'customer_name' => 'Table by the window', 'status' => 'paid', 'total_paise' => 12000,
        'buyer_gstin' => '27ABCDE1234F1Z5', 'buyer_name' => 'Acme Traders',
    ]);
});

it('refuses a buyer GSTIN that is not 15 characters in the GSTIN pattern', function () {
    $bill = cafeBill();
    add($bill, 'Water', 20);

    expect(fn () => pay($bill, ['cash' => 2000], '27ABCDE1234', 'Acme'))
        ->toThrow(CounterException::class, "The buyer's GSTIN doesn't look right.");
});

it('locks a paid bill', function () {
    $bill = cafeBill();
    $line = add($bill, 'Water', 20, qty: 2);
    pay($bill, ['cash' => 4000]);

    expect(fn () => add($bill, 'Water', 20))->toThrow(CounterException::class, 'This bill has already been paid: Cash, taken by ')
        ->and(fn () => app(RemoveOneItem::class)->handle($line, $this->staff))->toThrow(CounterException::class, 'This bill has already been paid: Cash, taken by ')
        ->and(fn () => app(ApplyDiscount::class)->handle($bill, Discount::amount(500), 'Late', $this->staff))->toThrow(CounterException::class, 'This bill has already been paid: Cash, taken by ')
        ->and($line->fresh()->qty)->toBe(2);
});

it('shows running time on the bill summary without saving it', function () {
    $session = app(StartSession::class)->handle(station('Snooker 1'), $this->staff);
    add($session->bill, 'Cold coffee', 90);
    $this->travel(45)->minutes();

    $summary = BillSummary::for($session->bill);

    expect($summary['running'])->toBeTrue()
        ->and(collect($summary['lines'])->map(fn ($l) => [$l['description'], $l['amount_paise'], $l['running']])->all())->toBe([
            ['Cold coffee', 9000, false],
            ['Snooker 1 · 45 min', 27000, true],
        ])
        ->and($summary['total_paise'])->toBe(36000)
        ->and(BillLine::where('type', 'time')->count())->toBe(0);
});

it('needs the buyer name when a buyer GSTIN is given', function () {
    $bill = cafeBill();
    add($bill, 'Water', 20);

    expect(fn () => pay($bill, ['cash' => 2000], '27ABCDE1234F1Z5', ' '))
        ->toThrow(CounterException::class, "Add the buyer's name for their GST bill.");
});

it('refuses payment while a tax category has no SAC code', function () {
    $this->club->taxCategories()->where('name', 'Table and gaming time')->update(['hsn_sac' => null]);
    $bill = snookerBill();

    expect(fn () => pay($bill, ['cash' => 43200]))->toThrow(CounterException::class, 'Set a SAC/HSN code for Table and gaming time first.');
});

it('discards an empty café bill opened by mistake', function () {
    $bill = cafeBill();
    app(DiscardBill::class)->handle($bill, $this->staff);

    expect(Bill::count())->toBe(0)
        ->and(Activity::where('action', 'bill.discarded')->count())->toBe(1);
});

it('refuses to discard a bill with items or table time on it', function () {
    $withItem = cafeBill();
    add($withItem, 'Water', 20);
    $withTime = app(StartSession::class)->handle(station('Pool 1'), $this->staff)->bill;

    expect(fn () => app(DiscardBill::class)->handle($withItem, $this->staff))
        ->toThrow(CounterException::class, 'Only an empty bill can be discarded.')
        ->and(fn () => app(DiscardBill::class)->handle($withTime, $this->staff))
        ->toThrow(CounterException::class, 'Only an empty bill can be discarded.')
        ->and(Bill::count())->toBe(2);
});
