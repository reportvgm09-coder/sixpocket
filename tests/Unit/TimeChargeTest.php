<?php

use App\Billing\Segment;
use App\Billing\TimeCharge;
use Carbon\CarbonImmutable;

function at(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2026-12-14 {$time}", 'Asia/Kolkata');
}

function amounts(array $lines): array
{
    return array_map(fn ($l) => [$l['minutes'], $l['amount_paise']], $lines);
}

it('charges snooker by the minute: 1 h 12 min is ₹432', function () {
    $lines = TimeCharge::lines([new Segment(36000, at('19:00'), at('20:12'), 'Snooker 1')]);

    expect(amounts($lines))->toBe([[72, 43200]])
        ->and($lines[0]['label'])->toBe('Snooker 1');
});

it('charges the 30-minute minimum for a short game: 20 min of pool is ₹90', function () {
    expect(amounts(TimeCharge::lines([new Segment(18000, at('19:00'), at('19:20'), 'Pool 1')])))
        ->toBe([[30, 9000]]);
});

it('rounds a time line to the nearest rupee: 50 min of PS5 for one is ₹167', function () {
    expect(amounts(TimeCharge::lines([new Segment(20000, at('19:00'), at('19:50'), 'PS5 1')])))
        ->toBe([[50, 16700]]);
});

it('rounds the session to the nearest minute', function () {
    $snooker = fn (string $end) => TimeCharge::lines([new Segment(36000, at('19:00:00'), at($end), 'Snooker 1')], 0);

    expect($snooker('19:45:30')[0]['minutes'])->toBe(46)
        ->and($snooker('19:45:29')[0]['minutes'])->toBe(45);
});

it('charges each PS5 part at its own rate and puts any shortfall on the last part', function () {
    $lines = TimeCharge::lines([
        new Segment(20000, at('19:00'), at('19:10'), 'PS5 1 · 1 player'),
        new Segment(25000, at('19:10'), at('19:20'), 'PS5 1 · 2 players'),
    ]);

    expect(amounts($lines))->toBe([[10, 3300], [20, 8300]]);
});

it('keeps part minutes adding up to the rounded session length', function () {
    $lines = TimeCharge::lines([
        new Segment(20000, at('19:00:00'), at('19:40:40'), 'PS5 1 · 1 player'),
        new Segment(25000, at('19:40:40'), at('20:21:20'), 'PS5 1 · 2 players'),
    ]);

    expect(array_sum(array_column($lines, 'minutes')))->toBe(81)
        ->and(amounts($lines))->toBe([[41, 13700], [40, 16700]]);
});

it('counts a session across midnight correctly', function () {
    $lines = TimeCharge::lines([new Segment(36000, at('23:40'), at('23:40')->addMinutes(72), 'Snooker 2')]);

    expect(amounts($lines))->toBe([[72, 43200]]);
});
