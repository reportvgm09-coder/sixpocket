<?php

use App\Support\Money;

it('formats paise as rupees with Indian digit grouping', function (int $paise, string $text) {
    expect(Money::format($paise))->toBe($text);
})->with([
    [45000, '₹450'],
    [4550, '₹45.50'],
    [12345678900, '₹12,34,56,789'],
    [100000, '₹1,000'],
    [0, '₹0'],
    [-30, '-₹0.30'],
]);
