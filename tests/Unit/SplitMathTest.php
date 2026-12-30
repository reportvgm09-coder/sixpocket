<?php

use App\Billing\BillMath;
use App\Billing\Discount;
use App\Billing\SplitMath;

function line(int $rupees, ?int $payer = null, int $rate = 1800): array
{
    return ['amount_paise' => $rupees * 100, 'rate_bp' => $rate, 'payer' => $payer];
}

function totals(array $shares): array
{
    return array_map(fn (array $s) => intdiv($s['total_paise'], 100), $shares);
}

it('shares equally, in whole rupees', function (int $rupees, int $payers, array $each) {
    expect(totals(SplitMath::shares([line($rupees)], 0, $payers)))->toBe($each);
})->with([
    [300, 4, [75, 75, 75, 75]],
    [350, 4, [88, 88, 87, 87]],
    [181, 2, [91, 90]],
    [100, 3, [34, 33, 33]],
]);

it('gives an item to the one who had it', function () {
    $shares = SplitMath::shares([line(180), line(120, payer: 2, rate: 500)], 0, 4);

    expect(totals($shares))->toBe([45, 45, 165, 45])->and($shares[2]['lines'][1])->toBe(12000)->and($shares[0]['lines'])->toBe([0 => 4500]);
});

it('takes a discount off everyone in proportion', function () {
    $shares = SplitMath::shares([line(200), line(100, payer: 0)], 3000, 2);

    expect(totals($shares))->toBe([180, 90])->and(array_column($shares, 'discount_paise'))->toBe([2000, 1000]);
});

it('says when a share cannot be made', function () {
    expect(fn () => SplitMath::shares([line(2)], 0, 4))->toThrow(InvalidArgumentException::class);
});

it('adds up exactly for any bill', function () {
    mt_srand(7);
    for ($n = 0; $n < 500; $n++) {
        $payers = mt_rand(2, 4);
        $lines = [['amount_paise' => mt_rand(3000, 90000), 'rate_bp' => 1800, 'payer' => null]];
        for ($i = mt_rand(0, 5); $i > 0; $i--) {
            $lines[] = ['amount_paise' => mt_rand(100, 30000), 'rate_bp' => 500, 'payer' => mt_rand(0, 2) ? null : mt_rand(0, $payers - 1)];
        }
        $sum = array_sum(array_column($lines, 'amount_paise'));
        $discount = mt_rand(0, 1) ? intdiv($sum * mt_rand(0, 40), 100) : 0;
        $whole = BillMath::totals($lines, $discount ? Discount::amount($discount) : null);

        $shares = SplitMath::shares($lines, $discount, $payers);

        expect(array_sum(array_column($shares, 'total_paise')))->toBe($whole['total_paise'])
            ->and(array_sum(array_column($shares, 'discount_paise')))->toBe($discount);
        foreach ($lines as $l => $line) {
            expect(array_sum(array_map(fn (array $s) => $s['lines'][$l] ?? 0, $shares)))->toBe($line['amount_paise']);
        }
        foreach ($shares as $share) {
            $own = array_map(fn (int $l, int $paise) => ['amount_paise' => $paise, 'rate_bp' => $lines[$l]['rate_bp']], array_keys($share['lines']), $share['lines']);
            expect(min($share['lines']))->toBeGreaterThan(0)
                ->and($share['total_paise'] % 100)->toBe(0)
                ->and(BillMath::totals($own, $share['discount_paise'] ? Discount::amount($share['discount_paise']) : null)['total_paise'])->toBe($share['total_paise']);
        }
    }
});
