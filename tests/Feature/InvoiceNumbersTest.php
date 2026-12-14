<?php

use App\Billing\InvoiceNumbers;
use App\Models\Club;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function ist(string $when): CarbonImmutable
{
    return CarbonImmutable::parse($when, 'Asia/Kolkata');
}

function nextNumber(Club $club, string $when): string
{
    return DB::transaction(fn () => app(InvoiceNumbers::class)->next($club, ist($when))['number']);
}

it('numbers invoices one after another within the financial year', function () {
    $club = readyClub();

    expect([nextNumber($club, '2026-12-14 20:00'), nextNumber($club, '2026-12-14 20:05'), nextNumber($club, '2027-01-02 18:00')])
        ->toBe(['SP1/2627/000001', 'SP1/2627/000002', 'SP1/2627/000003']);
});

it('starts the financial year on 1 April in India time', function () {
    expect(InvoiceNumbers::financialYear(ist('2027-03-31 23:59')))->toBe('2627')
        ->and(InvoiceNumbers::financialYear(ist('2027-04-01 00:01')))->toBe('2728')
        // 1 April 00:01 IST is still 31 March in UTC
        ->and(InvoiceNumbers::financialYear(ist('2027-04-01 00:01')->utc()))->toBe('2728');
});

it('restarts numbering in a new financial year', function () {
    $club = readyClub();
    nextNumber($club, '2027-03-31 23:59');

    expect(nextNumber($club, '2027-04-01 00:01'))->toBe('SP1/2728/000001');
});

it('counts each club separately', function () {
    $first = readyClub();
    $second = Club::create(['name' => 'Six Pocket Two', 'slug' => 'six-pocket-two', 'invoice_prefix' => 'SP2']);
    nextNumber($first, '2026-12-14 20:00');

    expect(nextNumber($second, '2026-12-14 20:00'))->toBe('SP2/2627/000001');
});

it('keeps every number within the 16 characters GST allows', function () {
    $club = readyClub();
    $club->update(['invoice_prefix' => 'SPXX']);

    expect(strlen(nextNumber($club, '2026-12-14 20:00')))->toBeLessThanOrEqual(16);
});
