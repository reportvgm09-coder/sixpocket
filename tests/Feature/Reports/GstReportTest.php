<?php

use App\Counter\AddMenuItem;
use App\Counter\CancelPaidBill;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Models\BillLine;
use App\Models\Club;
use App\Models\Hub;
use App\Models\User;
use App\Reports\Csv;
use App\Reports\DayRange;
use App\Reports\GstReport;
use App\Reports\PcFreshness;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    launchClub();
});

function gst(string $from, ?string $to = null): array
{
    $club = Club::current();

    return GstReport::for($club, DayRange::of($club, ist($from), ist($to ?? $from)));
}

it('builds the GST report from the stored line figures', function () {
    $time = paidBill(); // table time at 18% and a sandwich at 5%
    $cafe = nextPaidBill(); // a sandwich at 5%
    $club = Club::current();
    $staff = User::factory()->staff($club)->create();
    $b2b = app(OpenCafeBill::class)->handle($club, $staff);
    app(AddMenuItem::class)->handle($b2b, menuItem($club, 'Club sandwich', 120), $staff);
    $b2b = app(PayBill::class)->handle($b2b->fresh(), ['upi' => 12000], $staff, '27AAACS1234A1Z1', 'Acme Events');
    $gone = nextPaidBill();
    app(CancelPaidBill::class)->handle($gone, 'Paid twice', owner());

    $r = gst('2026-12-10');
    $kept = [$time->id, $cafe->id, $b2b->id];
    $byRate = fn (int $bp, string $col) => (int) BillLine::whereIn('bill_id', $kept)->where('tax_rate_bp', $bp)->sum($col);

    expect($r['invoices'])->toBe(4)
        ->and($r['first'])->toBe($time->invoice_number)
        ->and($r['last'])->toBe($gone->invoice_number)
        ->and($r['cancelled'])->toBe([$gone->invoice_number])
        ->and($r['by_rate'])->toBe([
            ['rate_bp' => 500, 'taxable_paise' => $byRate(500, 'taxable_paise'), 'cgst_paise' => $byRate(500, 'cgst_paise'),
                'sgst_paise' => $byRate(500, 'sgst_paise'), 'total_paise' => $byRate(500, 'taxable_paise') + $byRate(500, 'cgst_paise') + $byRate(500, 'sgst_paise')],
            ['rate_bp' => 1800, 'taxable_paise' => $byRate(1800, 'taxable_paise'), 'cgst_paise' => $byRate(1800, 'cgst_paise'),
                'sgst_paise' => $byRate(1800, 'sgst_paise'), 'total_paise' => $byRate(1800, 'taxable_paise') + $byRate(1800, 'cgst_paise') + $byRate(1800, 'sgst_paise')],
        ])
        ->and(array_column($r['by_code'], 'hsn_sac'))->toBe(['996331', '999692'])
        ->and($r['by_code'][1]['taxable_paise'])->toBe($byRate(1800, 'taxable_paise'))
        ->and($r['b2b'])->toBe([[
            'invoice_number' => $b2b->invoice_number, 'buyer_gstin' => '27AAACS1234A1Z1', 'buyer_name' => 'Acme Events',
            'taxable_paise' => (int) BillLine::where('bill_id', $b2b->id)->sum('taxable_paise'),
            'tax_paise' => (int) BillLine::where('bill_id', $b2b->id)->sum('cgst_paise') + (int) BillLine::where('bill_id', $b2b->id)->sum('sgst_paise'),
            'total_paise' => $b2b->total_paise,
        ]]);
});

it('is empty for a range with no invoices', function () {
    expect(gst('2026-11-01', '2026-11-30'))->toMatchArray(['invoices' => 0, 'first' => null, 'last' => null, 'cancelled' => [], 'by_rate' => [], 'by_code' => [], 'b2b' => []]);
});

it('dates a bill paid at 12:30 AM by its invoice, so it is in the next month', function () {
    $late = paidBill(station('Snooker 1'), 60, null, ist('2026-12-01 00:30'));

    expect(gst('2026-12-01', '2026-12-31'))->toMatchArray(['invoices' => 1, 'first' => $late->invoice_number])
        ->and(gst('2026-11-01', '2026-11-30')['invoices'])->toBe(0);
});

it('keeps a new financial year\'s first invoice out of March, past midnight on 31 March', function () {
    Carbon::setTestNow(ist('2027-04-01 01:00'));
    $march = paidBill(station('Snooker 1'), 60, null, ist('2027-03-31 23:00'));
    $april = paidBill(station('Snooker 2'), 60, null, ist('2027-04-01 00:30'));

    expect(gst('2027-03-01', '2027-03-31'))->toMatchArray(['invoices' => 1, 'last' => $march->invoice_number])
        ->and(gst('2027-04-01', '2027-04-30'))->toMatchArray(['invoices' => 1, 'first' => $april->invoice_number]);
});

it('writes the rates, the codes and the B2B invoices to CSV', function () {
    paidBill();

    $csv = GstReport::csv(gst('2026-12-10'));

    expect($csv)->toContain('GST rate,Taxable value,CGST,SGST,Total')
        ->and($csv)->toContain('18%,')
        ->and($csv)->toContain('HSN/SAC,Taxable value,CGST,SGST,Total')
        ->and($csv)->toContain('999692,');
});

it('warns that takings may be behind when the PC hasn\'t caught up', function () {
    giveClubAPc(null, ['caught_up_at' => ist('2026-12-10 19:42:10')]);
    Carbon::setTestNow(ist('2026-12-10 19:45'));

    expect(PcFreshness::notice(Club::current(), now()))
        ->toBe("The club PC last sent its records at 7:42 PM. Takings after that will appear when it's back online.");
});

it('says nothing when the PC is up to date or there is none', function () {
    expect(PcFreshness::notice(Club::current(), now()))->toBeNull();

    $hub = giveClubAPc(null, ['caught_up_at' => now()->subSeconds(30)]);
    expect(PcFreshness::notice(Club::current(), now()))->toBeNull();

    $hub->update(['caught_up_at' => now()->subHour(), 'revoked_at' => now()]);
    expect(PcFreshness::notice(Club::current(), now()))->toBeNull();
});

it('names the day when the PC last sent its records before today', function () {
    giveClubAPc(null, ['caught_up_at' => ist('2026-12-08 22:05')]);

    expect(PcFreshness::notice(Club::current(), now()))
        ->toBe("The club PC last sent its records at 10:05 PM on 8 Dec. Takings after that will appear when it's back online.");

    Hub::query()->update(['caught_up_at' => null]);
    expect(PcFreshness::notice(Club::current(), now()))
        ->toBe("The club PC hasn't sent its records yet. Takings will appear when it's back online.");
});

it('keeps typed text from running as a spreadsheet formula', function () {
    expect(Csv::write([['=HYPERLINK("x")', '-5.00', 'Acme, Inc', '@sum']]))
        ->toBe("\"'=HYPERLINK(\"\"x\"\")\",-5.00,\"Acme, Inc\",'@sum\r\n");
});
