<?php

use App\Counter\AddMenuItem;
use App\Counter\CounterException;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\RemoveOneItem;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\KitchenSlip;
use App\Models\MenuCategory;
use App\Models\User;
use App\Printing\Kitchen;
use App\Printing\PrinterSettings;
use App\Printing\PrintSlip;
use App\Printing\SendToKitchen;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create(['name' => 'Asha']);
    $this->chai = menuItem($this->club, 'Masala chai', 30);
    $this->sandwich = menuItem($this->club, 'Sandwich', 80);
    pcState();
    $this->printers = fakePrinters();
    (new PrinterSettings)->set('kitchen', 'Kitchen-80');
    $this->bill = app(OpenCafeBill::class)->handle($this->club, $this->staff);
});

function order(Bill $bill, $item, int $qty = 1)
{
    return app(AddMenuItem::class)->handle($bill, $item, test()->staff, $qty);
}

function sendSlip(Bill $bill, ?string $note = null): KitchenSlip
{
    return app(SendToKitchen::class)->handle($bill, $note, test()->staff);
}

function takeOff($line): void
{
    app(RemoveOneItem::class)->handle($line->fresh(), test()->staff);
}

test('one order is one slip, and sending twice does not make two', function () {
    order($this->bill, $this->chai, 2);
    order($this->bill, $this->sandwich);

    $slip = sendSlip($this->bill, 'less spicy');

    expect($slip->number)->toBe(1)
        ->and($slip->kind)->toBe(KitchenSlip::ORDER)
        ->and($slip->items)->toBe([['qty' => 2, 'name' => 'Masala chai'], ['qty' => 1, 'name' => 'Sandwich']])
        ->and($slip->place)->toBe('Café')
        ->and($slip->note)->toBe('less spicy')
        ->and($slip->fresh()->printed_at)->not->toBeNull()
        ->and(Activity::where('action', 'kitchen.sent')->count())->toBe(1);
    expect(fn () => sendSlip($this->bill))->toThrow(CounterException::class, 'Nothing new for the kitchen.');
    expect($this->printers->printed)->toHaveCount(1)
        ->and($this->printers->printed[0]['printer'])->toBe('Kitchen-80');
});

test('adding more later sends only the new items', function () {
    order($this->bill, $this->chai, 2);
    sendSlip($this->bill);
    order($this->bill, $this->chai);

    $slip = sendSlip($this->bill);

    expect($slip->number)->toBe(2)->and($slip->items)->toBe([['qty' => 1, 'name' => 'Masala chai']])
        ->and(app(Kitchen::class)->unsent($this->bill))->toBe([]);
});

test('a category that is not sent to the kitchen is never slipped', function () {
    order($this->bill, $this->chai);
    MenuCategory::query()->update(['kitchen' => false]);

    expect(app(Kitchen::class)->unsent($this->bill))->toBe([]);
    expect(fn () => sendSlip($this->bill))->toThrow(CounterException::class, 'Nothing new for the kitchen.');
});

test('a paid bill can still be sent, a cancelled one cannot', function () {
    order($this->bill, $this->chai);
    app(PayBill::class)->handle($this->bill->fresh(), ['cash' => 3000], $this->staff);

    expect(sendSlip($this->bill)->number)->toBe(1);

    $this->bill->fresh()->update(['status' => Bill::CANCELLED]);
    expect(fn () => sendSlip($this->bill))->toThrow(CounterException::class, 'This bill was cancelled.');
});

test('with no kitchen printer chosen nothing is marked as sent', function () {
    order($this->bill, $this->chai);
    (new PrinterSettings)->set('kitchen', null);

    expect(fn () => sendSlip($this->bill))->toThrow(CounterException::class, 'Choose a kitchen printer first.');
    expect(app(Kitchen::class)->unsent($this->bill))->toHaveCount(1)->and(KitchenSlip::count())->toBe(0);
});

test('only what was already sent gets a CANCEL slip', function () {
    $line = order($this->bill, $this->chai, 2);
    sendSlip($this->bill);
    order($this->bill, $this->chai);

    takeOff($line);
    expect(KitchenSlip::count())->toBe(1);

    takeOff($line);
    $cancel = KitchenSlip::where('number', 2)->firstOrFail();
    expect($cancel->kind)->toBe(KitchenSlip::CANCEL)
        ->and($cancel->items)->toBe([['qty' => 1, 'name' => 'Masala chai']])
        ->and($cancel->printed_at)->not->toBeNull()
        ->and($line->fresh()->sent_qty)->toBe(1);

    takeOff($line);
    expect(KitchenSlip::count())->toBe(3)->and($line->fresh())->toBeNull();
});

test('a slip that failed stays, and trying again prints the same one', function () {
    order($this->bill, $this->chai);
    $this->printers->fails = true;
    $slip = sendSlip($this->bill);

    expect($slip->fresh()->printed_at)->toBeNull()->and(app(Kitchen::class)->unsent($this->bill))->toBe([]);

    $this->printers->fails = false;
    expect(app(PrintSlip::class)->handle($slip->fresh()))->toBeTrue()
        ->and(app(PrintSlip::class)->handle($slip->fresh()))->toBeTrue();

    expect(KitchenSlip::count())->toBe(1)->and($slip->fresh()->printed_at)->not->toBeNull()
        ->and($this->printers->printed)->toHaveCount(1);
});

test('removing a sent item with no printer still removes it and keeps the slip to print', function () {
    $line = order($this->bill, $this->chai);
    sendSlip($this->bill);
    (new PrinterSettings)->set('kitchen', null);

    takeOff($line);

    expect($line->fresh())->toBeNull()
        ->and(KitchenSlip::where('kind', KitchenSlip::CANCEL)->firstOrFail()->printed_at)->toBeNull();
});

test('slip numbers start again each business day, and 12:30 AM is still the night before', function () {
    order($this->bill, $this->chai);
    Carbon::setTestNow(ist('2026-12-10 23:00'));
    expect(sendSlip($this->bill)->number)->toBe(1);

    order($this->bill, $this->chai);
    Carbon::setTestNow(ist('2026-12-11 00:30'));
    $late = sendSlip($this->bill);
    expect($late->number)->toBe(2)->and($late->business_day->toDateString())->toBe('2026-12-10');

    order($this->bill, $this->chai);
    Carbon::setTestNow(ist('2026-12-11 15:00'));
    expect(sendSlip($this->bill)->number)->toBe(1);
});
