<?php

use App\Counter\AddMenuItem;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Credit\Customers;
use App\Credit\TakeRepayment;
use App\Credit\WriteOff;
use App\Models\Club;
use App\Models\CreditAccount;
use App\Reports\DayRange;
use App\Reports\TakingsReport;
use App\Reports\TodaySummary;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->owner = owner();
    $this->club = Club::current();
    $this->ravi = app(Customers::class)->forPhone('9876543210', 'Ravi');
    CreditAccount::create(['club_id' => $this->club->id, 'customer_id' => $this->ravi->id, 'active' => true, 'limit_paise' => 500000]);
});

/** A ₹500 café bill put on Ravi's account. */
function creditBill(): void
{
    $bill = app(OpenCafeBill::class)->handle(test()->club, test()->owner);
    app(AddMenuItem::class)->handle($bill, menuItem(test()->club, 'Platter', 500), test()->owner);
    $bill->update(['customer_id' => test()->ravi->id]);
    app(PayBill::class)->handle($bill->fresh(), ['credit' => 50000], test()->owner);
}

function days(string $from, string $to): array
{
    return TakingsReport::for(Club::current(), DayRange::of(Club::current(), ist($from), ist($to)));
}

it('counts a credit bill as takings, and the repayment on the day it is made', function () {
    creditBill();
    Carbon::setTestNow(ist('2026-12-11 15:00'));
    app(TakeRepayment::class)->handle($this->club, $this->ravi, 30000, 'upi', $this->owner);
    app(WriteOff::class)->handle($this->club, $this->ravi, 5000, 'Moved away', $this->owner);

    [$tenth, $eleventh] = days('2026-12-10', '2026-12-11')['days'];
    expect($tenth['takings_paise'])->toBe(50000)
        ->and($tenth['methods']['credit'])->toBe(50000)
        ->and($tenth['collected'])->toBe(['cash' => 0, 'upi' => 0, 'card' => 0])
        ->and($eleventh['takings_paise'])->toBe(0)
        ->and($eleventh['collected']['upi'])->toBe(30000)
        ->and($eleventh['written_off_paise'])->toBe(5000);

    $rows = array_map(fn (string $line) => str_getcsv($line, escape: ''), explode("\n", trim(TakingsReport::csv(days('2026-12-10', '2026-12-11')))));
    $at = array_search('Card', $rows[0]);
    expect(array_slice($rows[0], $at + 1, 5))->toBe(['On credit', 'Credit collected (cash)', 'Credit collected (UPI)', 'Credit collected (card)', 'Written off'])
        ->and(array_slice($rows[3], $at + 1, 5))->toBe(['500.00', '0.00', '300.00', '0.00', '50.00']);
});

it('counts a repayment taken at 12:30 AM with the night before', function () {
    creditBill();
    Carbon::setTestNow(ist('2026-12-11 00:30'));
    app(TakeRepayment::class)->handle($this->club, $this->ravi, 20000, 'cash', $this->owner);

    expect(days('2026-12-10', '2026-12-10')['totals']['collected']['cash'])->toBe(20000);
});

it('shows on Home what the club is owed, and on Takings what was collected', function () {
    creditBill();
    app(TakeRepayment::class)->handle($this->club, $this->ravi, 5000, 'cash', $this->owner);

    expect(TodaySummary::for($this->club, now()))->owed_paise->toBe(45000)->owed_count->toBe(1);
    $this->get('/admin')->assertSee('Owed to the club ₹450 · 1 person');
    $this->get('/admin/takings')->assertSee('On credit')->assertSee('Credit collected')->assertSee('Written off');
});
