<?php

use App\Billing\BillSummary;
use App\Counter\CancelPaidBill;
use App\Counter\CheckInBooking;
use App\Counter\PayBill;
use App\Counter\PayOutCash;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Enums\PlayerMode;
use App\Models\BillLine;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Expense;
use App\Models\User;
use App\Reports\DayRange;
use App\Reports\TakingsReport;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    launchClub();
});

/**
 * The takings for one business day, or a range of them.
 */
function takings(string $from, ?string $to = null): array
{
    $club = Club::current();

    return TakingsReport::for($club, DayRange::of($club, ist($from), ist($to ?? $from)));
}

/**
 * The stored figure summed over some bills' lines.
 *
 * @param  list<string>  $billIds
 */
function lineSum(array $billIds, string $column, ?string $type = null): int
{
    return (int) BillLine::whereIn('bill_id', $billIds)->when($type, fn ($q) => $q->where('type', $type))->sum($column);
}

it('covers a business day from the last night\'s closing to this night\'s closing', function () {
    $range = DayRange::of(Club::current(), ist('2026-12-10'), ist('2026-12-10'));

    expect($range->start->equalTo(ist('2026-12-10 01:00')))->toBeTrue()
        ->and($range->end->equalTo(ist('2026-12-11 01:00')))->toBeTrue()
        ->and($range->dayOf(ist('2026-12-11 00:30')))->toBe('2026-12-10')
        ->and($range->dayOf(ist('2026-12-11 01:00')))->toBe('2026-12-11')
        ->and($range->dayOf(ist('2026-12-10 10:00')))->toBe('2026-12-10');
});

it('adds up a day: tables by game, café, discounts and payment methods', function () {
    $snooker = paidBill(station('Snooker 1'), 72, ['cash' => 50000]);
    $poolTotal = 18000 + 12000 - 5200; // an hour of pool + Club sandwich − ₹52 off, as paidBill() builds it
    $pool = paidBill(station('Pool 1'), 60, ['cash' => $poolTotal - 10000, 'upi' => 10000]);
    $ids = [$snooker->id, $pool->id];

    $t = takings('2026-12-10')['totals'];

    expect($pool->total_paise)->toBe($poolTotal)
        ->and($t['takings_paise'])->toBe($snooker->total_paise + $pool->total_paise)
        ->and($t['bills_count'])->toBe(2)
        ->and($t['tables_paise'])->toBe([
            'snooker' => lineSum([$snooker->id], 'total_paise', 'time'),
            'pool' => lineSum([$pool->id], 'total_paise', 'time'),
            'ps5_single' => 0,
            'ps5_double' => 0,
        ])
        ->and($t['cafe_paise'])->toBe(lineSum($ids, 'total_paise', 'cafe'))
        ->and($t['discount_paise'])->toBe($snooker->discount_paise + $pool->discount_paise)
        ->and($t['discount_count'])->toBe(2)
        ->and($t['discount_reasons'])->toBe(['Birthday'])
        ->and($t['gst_paise'])->toBe(lineSum($ids, 'cgst_paise') + lineSum($ids, 'sgst_paise'))
        // a split counts once in takings and in both methods
        ->and($t['methods'])->toBe(['cash' => 50000 + $poolTotal - 10000, 'upi' => 10000, 'card' => 0, 'credit' => 0]);
});

it('splits PS5 time by single and double players', function () {
    $club = Club::current();
    $staff = User::factory()->staff($club)->create();
    $session = app(StartSession::class)->handle(station('PS5 1'), $staff, null, null, PlayerMode::Double);
    $this->travel(60)->minutes();
    $bill = app(StopSession::class)->handle($session, $staff);
    app(PayBill::class)->handle($bill->fresh(), ['card' => BillSummary::for($bill->fresh())['total_paise']], $staff);

    $t = takings('2026-12-10')['totals'];

    expect($t['tables_paise']['ps5_double'])->toBe(lineSum([$bill->id], 'total_paise', 'time'))
        ->and($t['tables_paise']['ps5_single'])->toBe(0)
        ->and($t['methods']['card'])->toBe($bill->fresh()->total_paise);
});

it('counts a bill paid at 12:30 AM in the night it belongs to', function () {
    $late = paidBill(station('Snooker 1'), 60, null, ist('2026-12-11 00:30'));

    expect(takings('2026-12-10')['totals']['takings_paise'])->toBe($late->total_paise)
        ->and(takings('2026-12-11')['totals']['takings_paise'])->toBe(0)
        ->and(takings('2026-12-10')['days'][0]['day'])->toBe('2026-12-10');
});

it('lists every day of a range, with the totals over all of them', function () {
    $first = paidBill(station('Snooker 1'), 60, null, ist('2026-12-08 20:00'));
    $second = paidBill(station('Pool 1'), 60, null, ist('2026-12-10 13:00'));

    $r = takings('2026-12-08', '2026-12-10');

    expect(array_column($r['days'], 'day'))->toBe(['2026-12-08', '2026-12-09', '2026-12-10'])
        ->and(array_column($r['days'], 'takings_paise'))->toBe([$first->total_paise, 0, $second->total_paise])
        ->and($r['totals']['takings_paise'])->toBe($first->total_paise + $second->total_paise)
        ->and($r['totals']['bills_count'])->toBe(2);
});

it('leaves cancelled bills out of takings and counts them separately', function () {
    $kept = paidBill(station('Snooker 1'), 60);
    $gone = paidBill(station('Pool 1'), 60);
    app(CancelPaidBill::class)->handle($gone, 'Charged the wrong table', owner());

    $t = takings('2026-12-10')['totals'];

    expect($t['takings_paise'])->toBe($kept->total_paise)
        ->and($t['bills_count'])->toBe(1)
        ->and($t['cancelled_count'])->toBe(1)
        ->and($t['cancelled_paise'])->toBe($gone->total_paise)
        ->and($t['methods']['cash'])->toBe($kept->total_paise)
        ->and($t['tables_paise']['pool'])->toBe(0)
        ->and($t['gst_paise'])->toBe(lineSum([$kept->id], 'cgst_paise') + lineSum([$kept->id], 'sgst_paise'));
});

it('counts sessions by how they started, and no-shows', function () {
    $staff = User::factory()->staff(Club::current())->create();
    walkInAt(station('Snooker 1'), '2026-12-10 12:00');
    app(CheckInBooking::class)->handle(bookingAt(station('Pool 1'), '2026-12-10 15:00'), $staff, now());
    $phone = bookingAt(station('Pool 2'), '2026-12-10 15:00', 60, Booking::BOOKED, '+919800000002');
    $phone->update(['source' => Booking::PHONE]);
    app(CheckInBooking::class)->handle($phone, $staff, now());
    bookingAt(station('PS5 1'), '2026-12-10 13:00', 60, Booking::NO_SHOW);
    bookingAt(station('PS5 2'), '2026-12-11 13:00', 60, Booking::NO_SHOW); // another day

    $t = takings('2026-12-10')['totals'];

    expect($t['sessions'])->toBe(['walk_in' => 1, 'online' => 1, 'phone' => 1])
        ->and($t['no_shows'])->toBe(1);
});

it('subtracts panel and counter expenses', function () {
    $bill = paidBill();
    Expense::factory()->create(['spent_on' => '2026-12-10', 'amount_paise' => 20000, 'expense_category_id' => category('Rent')->id]);
    Expense::factory()->create(['spent_on' => '2026-12-11', 'amount_paise' => 99900]); // another day
    app(PayOutCash::class)->handle(Club::current(), 3500, category('Café supplies')->id, 'Milk', User::factory()->staff(Club::current())->create());

    $t = takings('2026-12-10')['totals'];

    expect($t['expenses_paise'])->toBe(23500)
        ->and($t['net_paise'])->toBe($bill->total_paise - 23500)
        ->and($t['net_after_gst_paise'])->toBe($bill->total_paise - $t['gst_paise'] - 23500);
});

it('writes one CSV row per day in rupees', function () {
    $bill = paidBill(station('Snooker 1'), 72, ['cash' => 50000]);

    $csv = TakingsReport::csv(takings('2026-12-09', '2026-12-10'));
    $rows = array_map('str_getcsv', preg_split("/\r?\n/", trim($csv)));

    expect($rows)->toHaveCount(4) // header, two days, total
        ->and($rows[0])->toContain('Day', 'Takings', 'Cash', 'UPI', 'Card', 'Snooker', 'Café', 'Expenses')
        ->and($rows[2][0])->toBe('2026-12-10')
        ->and($rows[2][array_search('Takings', $rows[0])])->toBe('500.00')
        ->and($rows[3][0])->toBe('Total');
});
