<?php

use App\Counter\CancelPaidBill;
use App\Filament\Pages\Charts;
use App\Models\Club;
use App\Reports\DayRange;
use App\Reports\Insights;
use App\Reports\TakingsReport;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 20:00'));
    launchClub();
});

it('adds up to the same takings as the Takings page', function () {
    paidBill(station('Snooker 1'), 73, null, ist('2026-12-08 18:00'));
    paidBill(station('PS5 1'), 47, null, ist('2026-12-10 00:30')); // still the 9th's business day
    Carbon::setTestNow(ist('2026-12-10 20:00'));

    $club = Club::current();
    $data = Insights::for($club, now(), 7);
    $report = TakingsReport::for($club, DayRange::of($club, ist('2026-12-04'), ist('2026-12-10')));

    expect($data['days'])->toHaveCount(7)
        ->and(array_sum(array_column($data['rows'], 7)))->toBe($report['totals']['takings_paise'])
        ->and(array_sum(array_column($data['rows'], 8)))->toBe(73 + 47)
        ->and(array_unique(array_column($data['rows'], 6)))->toHaveCount(2);

    foreach ($report['days'] as $i => $day) {
        $rows = array_filter($data['rows'], fn ($row) => $row[0] === $i);
        expect(array_sum(array_column($rows, 7)))->toBe($day['takings_paise']);
    }
    expect(array_values(array_unique(array_column($data['rows'], 2))))->toBe(['Snooker', 'Café', 'PS5'])
        ->and(array_column($data['rows'], 3))->toContain('Snooker 1', 'Club sandwich');
});

it('leaves out cancelled bills and older days', function () {
    $owner = owner();
    paidBill(station('Pool 1'), 60, null, ist('2026-11-25 18:00'));
    $bill = paidBill(station('Pool 2'), 60, null, ist('2026-12-09 18:00'));
    Carbon::setTestNow(ist('2026-12-10 20:00'));
    app(CancelPaidBill::class)->handle($bill, 'Wrong table', $owner);

    expect(Insights::for(Club::current(), now(), 7)['rows'])->toBe([])
        ->and(Insights::for(Club::current(), now(), 30)['rows'])->not->toBe([]);
});

it('gives the owner\'s page its figures, and a month for an unknown range', function () {
    owner();
    paidBill();

    Livewire::test(Charts::class)->assertSeeHtml('sixPocketInsights')
        ->call('insights', 5000)
        ->assertReturned(fn ($data) => count($data['days']) === 30 && $data['rows'] !== []);
});
