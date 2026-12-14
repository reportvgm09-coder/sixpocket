<?php

use App\Billing\BillMath;
use App\Billing\Discount;

$snooker = ['amount_paise' => 43200, 'rate_bp' => 1800];   // ₹432 table time at 18%
$sandwich = ['amount_paise' => 12000, 'rate_bp' => 500];   // ₹120 café at 5%

it('works out GST from a price that includes it', function () use ($snooker, $sandwich) {
    $totals = BillMath::totals([$snooker, $sandwich], null);

    expect($totals['lines'][0])->toMatchArray(['net_paise' => 43200, 'taxable_paise' => 36610, 'cgst_paise' => 3295, 'sgst_paise' => 3295])
        ->and($totals['lines'][1])->toMatchArray(['net_paise' => 12000, 'taxable_paise' => 11429, 'cgst_paise' => 286, 'sgst_paise' => 285])
        ->and($totals)->toMatchArray(['subtotal_paise' => 55200, 'discount_paise' => 0, 'round_off_paise' => 0, 'total_paise' => 55200]);
});

it('spreads a discount over the lines before working out the tax', function () use ($snooker, $sandwich) {
    $totals = BillMath::totals([$snooker, $sandwich], Discount::amount(5200));

    expect($totals['lines'][0])->toMatchArray(['discount_share_paise' => 4070, 'net_paise' => 39130, 'taxable_paise' => 33161, 'cgst_paise' => 2985, 'sgst_paise' => 2984])
        ->and($totals['lines'][1])->toMatchArray(['discount_share_paise' => 1130, 'net_paise' => 10870, 'taxable_paise' => 10352, 'cgst_paise' => 259, 'sgst_paise' => 259])
        ->and($totals)->toMatchArray(['discount_paise' => 5200, 'round_off_paise' => 0, 'total_paise' => 50000]);
});

it('sums tax by rate for the invoice', function () use ($snooker, $sandwich) {
    $totals = BillMath::totals([$snooker, $snooker, $sandwich], null);

    expect($totals['tax_by_rate'][1800])->toBe(['taxable_paise' => 73220, 'cgst_paise' => 6590, 'sgst_paise' => 6590])
        ->and($totals['tax_by_rate'][500])->toBe(['taxable_paise' => 11429, 'cgst_paise' => 286, 'sgst_paise' => 285]);
});

it('rounds the total to the rupee with a round-off line', function () {
    $totals = BillMath::totals([['amount_paise' => 16700, 'rate_bp' => 1800]], Discount::percent(10));

    expect($totals)->toMatchArray(['discount_paise' => 1670, 'round_off_paise' => -30, 'total_paise' => 15000]);
});

it('never takes off more than the bill', function () use ($sandwich) {
    $totals = BillMath::totals([$sandwich], Discount::amount(99900));

    expect($totals)->toMatchArray(['discount_paise' => 12000, 'total_paise' => 0])
        ->and($totals['lines'][0])->toMatchArray(['taxable_paise' => 0, 'cgst_paise' => 0, 'sgst_paise' => 0]);
});

it('handles a bill with no lines', function () {
    expect(BillMath::totals([], Discount::amount(500)))->toMatchArray(['subtotal_paise' => 0, 'discount_paise' => 0, 'total_paise' => 0]);
});
