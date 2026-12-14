<?php

use App\Support\IndianMobile;

it('turns the ways people type a mobile number into +91 and 10 digits', function (string $typed) {
    expect(IndianMobile::normalize($typed))->toBe('+919876543210');
})->with([
    'plain 10 digits' => '9876543210',
    'with spaces' => '98765 43210',
    'with +91 and a dash' => '+91 98765-43210',
    'with 91 in front' => '919876543210',
    'with a leading 0' => '09876543210',
    'with brackets' => '(+91) 98765 43210',
]);

it('rejects text that is not an Indian mobile number', function (string $typed) {
    expect(IndianMobile::normalize($typed))->toBeNull();
})->with([
    'too short' => '98765',
    'too long' => '98765432101',
    'starts with 5' => '5876543210',
    'landline with STD code' => '02212345678',
    'an email' => 'owner@sixpocket.in',
    'empty' => '',
]);
