<?php

use App\Billing\BillSummary;
use App\Billing\Discount;
use App\Counter\AddMenuItem;
use App\Counter\ApplyDiscount;
use App\Counter\ChooseWhoPays;
use App\Counter\CounterBoard;
use App\Counter\CounterException;
use App\Counter\MatchStart;
use App\Counter\PayBill;
use App\Counter\Payer;
use App\Counter\RemoveOneItem;
use App\Counter\StartMatch;
use App\Counter\StopSession;
use App\Counter\UndoSplit;
use App\Credit\Balance;
use App\Credit\Customers;
use App\Filament\Resources\Bills\Pages\ListBills;
use App\Members\EndMembership;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\CreditEntry;
use App\Models\Payment;
use App\Models\User;
use App\Printing\Kitchen;
use App\Reports\DayRange;
use App\Reports\Insights;
use App\Reports\TakingsReport;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 20:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->boss = User::factory()->owner($this->club)->create();
    [$this->arjun, $this->rohan, $this->priya] = [member('9800000011', 'Arjun'), member('9800000012', 'Rohan'), member('9800000013', 'Priya')];
    $this->chai = menuItem($this->club, 'Masala chai', 60);
});

/** An hour on Pool 2 (₹180) and two chai (₹120): ₹300, stopped. */
function teamGame(?array $players = null): Bill
{
    $test = test();
    $players ??= [$test->arjun->id, $test->rohan->id, $test->priya->id, null];
    $session = app(StartMatch::class)->handle(station('Pool 2'), $test->staff, new MatchStart(match: 'members', players: $players));
    app(AddMenuItem::class)->handle($session->bill, $test->chai, $test->staff, 2);
    Carbon::setTestNow(now()->addHour());

    return app(StopSession::class)->handle($session, $test->staff);
}

/** @param  array<int, bool>  $who  player position => on account */
function whoPays(Bill $bill, array $who, array $lineFor = [], ?int $total = null): array
{
    $players = $bill->sessions()->first()->players->keyBy('position');
    $payers = array_map(fn (int $position, bool $onAccount) => new Payer($players[$position]->id, $onAccount), array_keys($who), $who);
    $lineFor = array_map(fn (int $position) => $players[$position]->id, $lineFor);

    return app(ChooseWhoPays::class)->handle($bill, $payers, $lineFor, $total ?? BillSummary::for($bill)['total_paise'], test()->staff);
}

const ALL = [1 => true, 2 => true, 3 => true, 4 => false];

it('splits a team match: members on their accounts, the guest pays now', function () {
    $bill = teamGame();
    $shares = whoPays($bill, ALL);

    expect($shares)->toHaveCount(4)
        ->and($bill->fresh())->status->toBe(Bill::SPLIT)->invoice_number->toBeNull()
        ->and(array_map(fn (Bill $b) => [$b->customer_name, $b->status, BillSummary::for($b)['total_paise']], $shares))->toBe([
            ['Arjun', Bill::PAID, 7500], ['Rohan', Bill::PAID, 7500], ['Priya', Bill::PAID, 7500], [null, Bill::OPEN, 7500],
        ])
        ->and(collect($shares)->pluck('invoice_number')->filter()->unique())->toHaveCount(3)
        ->and(Balance::of($this->club, $this->arjun))->toBe(7500)
        ->and(Balance::of($this->club, $this->priya))->toBe(7500)
        ->and(CounterBoard::label($shares[3]))->toBe('Pool 2 · Guest')
        ->and(CounterBoard::label($shares[0]))->toBe('Pool 2 · Arjun');

    $paid = app(PayBill::class)->handle($shares[3], ['cash' => 7500], $this->staff);
    expect($paid->invoice_number)->not->toBeNull();

    $day = TakingsReport::for($this->club, DayRange::of($this->club, now(), now()))['totals'];
    expect($day['takings_paise'])->toBe(30000)->and($day['cafe_paise'])->toBe(12000)->and($day['tables_paise']['pool'])->toBe(18000)
        ->and($day['methods'])->toBe(['cash' => 7500, 'upi' => 0, 'card' => 0, 'credit' => 22500])
        ->and($day['sessions']['walk_in'])->toBe(1);
});

it('puts the whole bill on one player', function () {
    $bill = teamGame();
    $shares = whoPays($bill, [2 => true]);

    expect($shares)->toHaveCount(1)->and($shares[0]->is($bill))->toBeTrue()
        ->and($shares[0])->status->toBe(Bill::PAID)->customer_name->toBe('Rohan')->total_paise->toBe(30000)
        ->and(Balance::of($this->club, $this->rohan))->toBe(30000);
});

it('lets the guest pay it all now', function () {
    $bill = teamGame();
    [$open] = whoPays($bill, [4 => false]);

    expect($open)->status->toBe(Bill::OPEN)->customer_id->toBeNull()->and(CreditEntry::count())->toBe(0);
});

it('splits between the losers', function () {
    $shares = whoPays(teamGame(), [1 => true, 2 => false]);

    expect(array_map(fn (Bill $b) => [$b->customer_name, $b->status, BillSummary::for($b)['total_paise']], $shares))
        ->toBe([['Arjun', Bill::PAID, 15000], ['Rohan', Bill::OPEN, 15000]]);
});

it('gives an item to the player who had it', function () {
    $bill = teamGame();
    $chai = $bill->lines->firstWhere('type', BillLine::CAFE);
    $shares = whoPays($bill, ALL, [$chai->id => 4]);

    expect(array_map(fn (Bill $b) => BillSummary::for($b)['total_paise'], $shares))->toBe([4500, 4500, 4500, 16500])
        ->and($shares[3]->lines->pluck('description')->all())->toContain('Masala chai')
        ->and($shares[3]->lines->firstWhere('type', 'cafe')->qty)->toBe(2);
});

it('shares a discount too', function () {
    $bill = teamGame();
    app(ApplyDiscount::class)->handle($bill, Discount::percent(10), 'Regulars', $this->staff);
    $shares = whoPays($bill->fresh(), ALL);

    expect(collect($shares)->sum(fn (Bill $b) => BillSummary::for($b)['total_paise']))->toBe(27000)
        ->and($shares[0]->discount_reason)->toBe('Regulars');
});

it('never puts a guest on an account', function () {
    expect(fn () => whoPays(teamGame(), [1 => true, 4 => true]))->toThrow(CounterException::class, 'A guest pays now.')
        ->and(Bill::count())->toBe(1);
});

it('leaves a share over the limit to be paid now', function () {
    $this->club->update(['credit_limit_paise' => 7400]);
    $shares = whoPays(teamGame(), ALL);

    expect(collect($shares)->pluck('status')->unique()->all())->toBe([Bill::OPEN])->and(CreditEntry::count())->toBe(0);
});

it('leaves someone whose membership ended during the game to pay now', function () {
    $bill = teamGame();
    app(EndMembership::class)->handle($this->club, $this->rohan, $this->boss);
    $shares = whoPays($bill, ALL);

    expect($shares[1]->status)->toBe(Bill::OPEN)->and($shares[0]->status)->toBe(Bill::PAID);
});

it('refuses what does not fit', function (Closure $try, string $why) {
    $bill = teamGame();
    expect(fn () => $try->call($this, $bill))->toThrow(CounterException::class, $why)->and(Payment::count())->toBe(0);
})->with([
    'nobody' => [fn ($bill) => whoPays($bill, []), 'Choose who pays.'],
    'an old total' => [fn ($bill) => whoPays($bill, ALL, total: 24000), 'The bill is now ₹300. Check it again.'],
    'table time given to one' => [fn ($bill) => whoPays($bill, ALL, [$bill->lines->firstWhere('type', 'time')->id => 1]), 'Only café items'],
    'an item for someone not paying' => [fn ($bill) => whoPays($bill, [1 => true, 2 => true], [$bill->lines->firstWhere('type', 'cafe')->id => 3]), 'isn’t paying'],
]);

it('waits until the table is stopped', function () {
    $session = app(StartMatch::class)->handle(station('Pool 2'), $this->staff, new MatchStart(match: 'members', players: [$this->arjun->id, null]));

    expect(fn () => whoPays($session->bill, [1 => true, 2 => false]))->toThrow(CounterException::class, 'Stop Pool 2 first.');
});

it('splits a bill once, and keeps the shares as they are', function () {
    $bill = teamGame();
    $shares = whoPays($bill, ALL);

    expect(fn () => whoPays($bill, ALL))->toThrow(CounterException::class, 'This bill has already been split.')
        ->and(fn () => app(PayBill::class)->handle($bill, ['cash' => 30000], $this->staff))->toThrow(CounterException::class, 'already been split')
        ->and(fn () => app(AddMenuItem::class)->handle($shares[3], $this->chai, $this->staff))->toThrow(CounterException::class, 'This is a share of a split bill.')
        ->and(fn () => app(RemoveOneItem::class)->handle($shares[3]->lines->firstWhere('type', 'cafe'), $this->staff))->toThrow(CounterException::class, 'share')
        ->and(fn () => app(ApplyDiscount::class)->handle($shares[3], Discount::percent(10), 'Regulars', $this->staff))->toThrow(CounterException::class, 'share')
        ->and(Bill::count())->toBe(5);
});

it('can be undone until someone has paid', function () {
    $bill = teamGame();
    whoPays($bill, [1 => false, 2 => false, 3 => false, 4 => false]);
    app(UndoSplit::class)->handle($bill, $this->staff);

    expect(Bill::sole())->status->toBe(Bill::OPEN)->and(BillSummary::for($bill->fresh())['total_paise'])->toBe(30000);

    whoPays($bill, ALL);
    expect(fn () => app(UndoSplit::class)->handle($bill, $this->staff))->toThrow(CounterException::class, 'Someone has already paid.')
        ->and(Bill::count())->toBe(5);
});

it('leaves the first bill out of every list and count', function () {
    $bill = teamGame([$this->arjun->id, $this->rohan->id]);
    whoPays($bill, [1 => true, 2 => false]);

    expect(array_column(CounterBoard::for($this->club, now())['open_bills'], 'label'))->toBe(['Pool 2 · Rohan'])
        ->and(app(Customers::class)->visits($this->club, $this->arjun))->toBe(1);
});

it('can still send the food to the kitchen from the first bill, once', function () {
    $this->chai->category->update(['kitchen' => true]);
    $bill = teamGame();
    $shares = whoPays($bill, ALL);

    expect(app(Kitchen::class)->unsent($bill->fresh()))->toHaveCount(1)
        ->and(app(Kitchen::class)->unsent($shares[3]))->toBe([]);
});

it('shows the owner the shares, not the first bill', function () {
    $bill = teamGame();
    $shares = whoPays($bill, ALL);
    $this->actingAs($this->boss);

    Livewire::test(ListBills::class)
        ->assertCanSeeTableRecords($shares)->assertCanNotSeeTableRecords([$bill])
        ->assertSee('Pool 2 · Arjun (share)');
});

it('keeps the game on the PC until every share has gone', function () {
    $bill = teamGame([$this->arjun->id, null]);
    [, $guest] = whoPays($bill, [1 => true, 2 => false]);
    config(['sixpocket.mode' => 'hub']);
    Carbon::setTestNow(now()->addDays(100));
    CreditEntry::query()->delete();
    $prune = fn () => $this->artisan('sixpocket:hub-prune')->assertSuccessful();

    $prune();
    expect(Bill::orderBy('id')->pluck('status')->all())->toBe([Bill::SPLIT, Bill::OPEN]);

    Bill::whereKey($guest->id)->toBase()->update(['status' => Bill::PAID, 'paid_at' => now()->subDays(95)]);
    $prune();
    $prune();
    expect(Bill::count())->toBe(0);
});

it('gives each share its part of the time played on the owner\'s charts', function () {
    whoPays(teamGame(), [1 => true, 2 => true]);

    $rows = collect(Insights::for($this->club, now(), 7)['rows']);

    expect($rows->sum(fn ($row) => $row[7]))->toBe(30000)
        ->and($rows->sum(fn ($row) => $row[8]))->toBe(60)
        ->and($rows->where(2, 'Café')->sum(fn ($row) => $row[10]))->toEqualWithDelta(2, 0.01)
        ->and($rows->where(2, 'Pool')->pluck(3)->unique()->all())->toBe(['Pool 2'])
        ->and($rows->where(2, 'Café')->pluck(3)->unique()->all())->toBe(['Masala chai'])
        ->and($rows->pluck(4)->unique()->all())->toBe(['On credit']);
});
