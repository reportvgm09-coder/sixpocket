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

it('formats a GST rate in basis points as a percentage', function (int $bp, string $text) {
    expect(Money::rate($bp))->toBe($text);
})->with([[1800, '18%'], [900, '9%'], [250, '2.5%'], [125, '1.25%'], [0, '0%']]);
