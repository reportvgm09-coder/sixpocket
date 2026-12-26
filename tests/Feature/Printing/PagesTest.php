<?php

use App\Models\Bill;
use App\Models\KitchenSlip;
use App\Models\User;
use App\Printing\ReceiptPage;
use App\Printing\SlipPage;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 21:14'));
});

function slipFor(array $with = []): KitchenSlip
{
    $club = readyClub();
    $user = User::factory()->staff($club)->create(['name' => 'Asha']);

    return KitchenSlip::create([...[
        'club_id' => $club->id, 'bill_id' => '01JXXXXXXXXXXXXXXXXXXXXXXX', 'business_day' => '2026-12-10',
        'number' => 12, 'kind' => KitchenSlip::ORDER, 'items' => [['qty' => 2, 'name' => 'Masala chai']],
        'place' => 'Snooker 1 · Ravi', 'note' => 'less spicy', 'user_id' => $user->id,
    ], ...$with]);
}

test('the receipt carries the whole tax invoice and needs no other file', function () {
    $bill = paidBillWith(menuItem(launchClub(), 'Platter', 500));

    $html = app(ReceiptPage::class)->html($bill);

    expect($html)->toContain($bill->invoice_number, '27AAAAA0000A1Z5', 'Platter', 'CGST', 'SGST', '₹500', 'Cash', '80mm', '<style>')
        ->and($html)->toContain($bill->lines->first()->hsn_sac)
        ->and($html)->not->toContain('<link', '<script', 'CANCELLED');
});

test('a cancelled bill says so', function () {
    $bill = paidBillWith(menuItem(launchClub(), 'Platter', 500));
    $bill->update(['status' => Bill::CANCELLED, 'cancelled_at' => now()]);

    expect(app(ReceiptPage::class)->html($bill->fresh()))->toContain('CANCELLED');
});

test('the slip says what to make and for whom, and no prices', function () {
    $html = app(SlipPage::class)->html(slipFor());

    expect($html)->toContain('KITCHEN', '12', 'Snooker 1 · Ravi', '2 ×', 'Masala chai', 'less spicy', 'Asha', '9:14 PM', '<style>')
        ->and($html)->not->toContain('₹', 'COPY', 'CANCEL', '<link', '<script');
});

test('a copy and a cancellation are marked', function () {
    $slip = slipFor(['kind' => KitchenSlip::CANCEL]);

    expect(app(SlipPage::class)->html($slip, copy: true))->toContain('CANCEL', 'COPY');
});

test('any character in a name or note prints as typed', function () {
    $html = app(SlipPage::class)->html(slipFor([
        'items' => [['qty' => 1, 'name' => '<b>#1 & चाय</b>']], 'note' => '100% <i>hot</i>',
    ]));

    expect($html)->toContain('&lt;b&gt;#1 &amp; चाय&lt;/b&gt;', '100% &lt;i&gt;hot&lt;/i&gt;');
});
