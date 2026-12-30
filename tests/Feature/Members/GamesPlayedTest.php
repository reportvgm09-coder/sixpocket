<?php

use App\Counter\AddMenuItem;
use App\Counter\ChooseWhoPays;
use App\Counter\MatchStart;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\Payer;
use App\Counter\StartMatch;
use App\Counter\StopSession;
use App\Credit\Customers;
use App\Credit\RemoveCustomerDetails;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Livewire\Counter;
use App\Models\Bill;
use App\Models\PlaySession;
use App\Models\SessionPlayer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 18:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->boss = User::factory()->owner($this->club)->create();
    $this->ravi = signInMember('9876543210', 'Ravi Kumar');
    $this->meera = member('9800000022', 'Meera');
});

/** An hour of Ravi v Meera, paid by the players at these positions, on their accounts. */
function played(array $payers): Bill
{
    $test = test();
    $session = app(StartMatch::class)->handle(station('Pool 2'), $test->staff, new MatchStart(match: 'members', players: [$test->ravi->id, $test->meera->id]));
    Carbon::setTestNow(now()->addHour());
    $bill = app(StopSession::class)->handle($session, $test->staff);
    $players = $session->players()->get();
    app(ChooseWhoPays::class)->handle($bill, array_map(fn (int $i) => new Payer($players[$i]->id, true), $payers), [], 18000, $test->staff);

    return $bill->fresh();
}

it('counts a game once for everyone who played, whoever paid', function (array $payers) {
    played($payers);
    $customers = app(Customers::class);

    expect($customers->visits($this->club, $this->ravi))->toBe(1)->and($customers->visits($this->club, $this->meera))->toBe(1);
    Livewire::actingAs($this->boss)->test(ListCustomers::class)
        ->assertTableColumnStateSet('visits', 1, $this->ravi)->assertTableColumnStateSet('visits', 1, $this->meera)
        ->assertTableColumnFormattedStateSet('last_visit', '10 Dec 2026', $this->meera)
        ->sortTable('visits', 'desc')->sortTable('last_visit', 'desc')->assertSuccessful();
    Livewire::actingAs($this->staff)->test(Counter::class)->call('openCustomer', $this->meera->id)->assertSee('1 visit')->assertSee('last 10 Dec');
})->with(['one pays' => [[0]], 'split' => [[0, 1]]]);

it('adds the visits a customer only paid for', function () {
    played([0]);
    $cafe = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    app(AddMenuItem::class)->handle($cafe, menuItem($this->club, 'Water', 20), $this->staff);
    $cafe->update(['customer_id' => $this->ravi->id]);
    app(PayBill::class)->handle($cafe, ['cash' => 2000], $this->staff);

    expect(app(Customers::class)->visits($this->club, $this->ravi))->toBe(2);
});

it('shows a member the games someone else paid for, and only their own bills', function () {
    $bill = played([1]);
    $this->get('/account')->assertOk()->assertSee('Played: Pool 2')->assertSee('Thu 10 Dec 2026')
        ->assertDontSee($bill->invoice_number)->assertDontSee('Meera')->assertDontSee('98000 00022');

    $own = played([0]);
    $this->get('/account')->assertSee($own->invoice_number);
    expect(substr_count($this->get('/account')->getContent(), 'Played: Pool 2'))->toBe(1);
});

it('shows the owner the games and who played', function () {
    played([1]);
    Livewire::actingAs($this->boss)->test(ViewCustomer::class, ['record' => $this->ravi->id])->assertSee('Games')->assertSee('Ravi v Meera');
});

it('leaves a guest where a deleted customer played', function () {
    played([0]);
    app(RemoveCustomerDetails::class)->handle($this->meera, $this->boss);

    expect(PlaySession::sole()->playersLabel())->toBe('Ravi v Guest')->and(SessionPlayer::count())->toBe(2);
});

it('keeps someone who only played, never paid, for 12 months', function () {
    Carbon::setTestNow(ist('2025-06-01 18:00'));
    $old = member('9800000033', 'Dev');
    Carbon::setTestNow(ist('2026-12-10 18:00'));
    $session = app(StartMatch::class)->handle(station('Pool 1'), $this->staff, new MatchStart(match: 'members', players: [$this->ravi->id, $old->id]));
    app(StopSession::class)->handle($session, $this->staff);

    $this->artisan('customers:prune');
    expect($old->fresh()->phone)->not->toBeNull();

    Carbon::setTestNow(ist('2027-12-12 18:00'));
    $this->artisan('customers:prune');
    expect($old->fresh()->phone)->toBeNull();
});

it('says the club keeps who played', function () {
    $this->get('/privacy')->assertSee('which members played');
});
