<?php

use App\Billing\BillSummary;
use App\Counter\AddMenuItem;
use App\Counter\CounterException;
use App\Counter\MatchPlayers;
use App\Counter\MatchStart;
use App\Counter\OpenCafeBill;
use App\Counter\StartMatch;
use App\Enums\PlayerMode;
use App\Livewire\Counter;
use App\Models\Bill;
use App\Models\KitchenSlip;
use App\Models\PlaySession;
use App\Models\User;
use App\Printing\PrinterSettings;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 20:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->actingAs($this->staff);
    [$this->arjun, $this->rohan, $this->priya] = [member('9800000011', 'Arjun'), member('9800000012', 'Rohan'), member('9800000013', 'Priya')];
    $this->chai = menuItem($this->club, 'Masala chai', 60);
});

/** @param  list<?int>  $players */
function liveMatch(array $players): PlaySession
{
    return app(StartMatch::class)->handle(station('Pool 2'), test()->staff, new MatchStart(match: 'members', players: $players));
}

/** @return list<array{0: ?int, 1: int}> each café line's player position and how many */
function itemsByPosition(PlaySession $session): array
{
    $positions = $session->players()->pluck('position', 'id');

    return $session->bill->lines()->get()->map(fn ($l) => [$positions[$l->session_player_id] ?? null, $l->qty])->all();
}

it('asks which player a café item is for, while they play', function () {
    $session = liveMatch([$this->arjun->id, $this->rohan->id]);
    [$arjun, $rohan] = $session->players->pluck('id')->all();

    $page = Livewire::test(Counter::class)->call('openBill', $session->bill_id)->call('addItem', $this->chai->id)
        ->assertSeeInOrder(['Who is the', 'Masala chai', 'Arjun', 'Rohan', 'Everyone, shared']);
    expect($session->bill->lines()->count())->toBe(0);

    $page->call('addItemFor', $rohan)->assertDontSee('Who is the')->assertSee('for Rohan')
        ->call('addItem', $this->chai->id)->call('addItemFor', $rohan)
        ->call('addItem', $this->chai->id)->call('addItemFor', $arjun)
        ->call('addItem', $this->chai->id)->call('addItemFor')
        ->call('addItem', $this->chai->id)->call('cancelAddItem')->assertDontSee('Who is the');

    expect(itemsByPosition($session))->toBe([[2, 2], [1, 1], [null, 1]]);
});

it('charges each player for their own items when they split', function () {
    $session = liveMatch([$this->arjun->id, $this->rohan->id]);
    [$arjun, $rohan] = $session->players->pluck('id')->all();
    $page = Livewire::test(Counter::class)->call('openBill', $session->bill_id)->call('addItem', $this->chai->id)->call('addItemFor', $rohan);
    Carbon::setTestNow(now()->addHour());

    // ₹180 of pool between them, and Rohan's ₹60 chai
    $page->call('stop', $session->id)->assertSet('sheet', 'who-pays')->assertSee('₹90')->assertSee('₹150')
        ->call('togglePayer', $rohan)->assertSee('Arjun pays ₹240')
        ->call('togglePayer', $rohan)->assertSee('₹150')
        ->call('confirmWhoPays', 24000);

    expect(Bill::whereNotNull('split_from_id')->orderBy('id')->get()->map(fn (Bill $b) => [$b->customer_name, BillSummary::for($b)['total_paise']])->all())
        ->toBe([['Arjun', 9000], ['Rohan', 15000]]);
});

it('does not ask when there is nobody to choose between', function () {
    $bill = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    Livewire::test(Counter::class)->call('openBill', $bill->id)->call('addItem', $this->chai->id)->assertDontSee('Who is the');
    $alone = app(StartMatch::class)->handle(station('PS5 1'), $this->staff, new MatchStart(match: 'non_members', mode: PlayerMode::Single));
    Livewire::test(Counter::class)->call('openBill', $alone->bill_id)->call('addItem', $this->chai->id)->assertDontSee('Who is the');

    expect($bill->lines()->count())->toBe(1)->and($alone->bill->lines()->count())->toBe(1);
});

it('asks for Player 1 or Player 2 on a non-members table', function () {
    $session = app(StartMatch::class)->handle(station('Pool 1'), $this->staff, new MatchStart(match: 'non_members'));
    $page = Livewire::test(Counter::class)->call('openBill', $session->bill_id)->call('addItem', $this->chai->id)
        ->assertSeeInOrder(['Who is the', 'Player 1', 'Player 2', 'Everyone, shared'])
        ->call('addItemFor', '2')->assertSee('for Player 2')->assertDontSee('for Guest')
        ->call('addItem', $this->chai->id)->call('addItemFor', '2');
    expect(itemsByPosition($session))->toBe([[2, 2]])->and($session->players()->count())->toBe(1);

    // ₹180 of pool and two chai
    Carbon::setTestNow(now()->addHour());
    $page->call('stop', $session->id)->assertSet('sheet', 'bill')->assertSee('How are they paying?')->assertSee('Player 1 ₹90 · Player 2 ₹210')->assertDontSee('Paid in full by')
        ->call('payAsOne')->assertSee('Paid in full by')->assertDontSee('How are they paying?')
        ->call('askHowToPay')->assertSee('How are they paying?')->call('payAsOne')
        ->call('pay', 'cash', 30000);
    expect($session->bill->fresh()->status)->toBe(Bill::PAID);
});

it('splits a non-members bill by player, each with a bill of their own', function () {
    $session = app(StartMatch::class)->handle(station('Pool 1'), $this->staff, new MatchStart(match: 'non_members'));
    app(AddMenuItem::class)->handle($session->bill, $this->chai, $this->staff, playerId: '2');
    app(AddMenuItem::class)->handle($session->bill, $this->chai, $this->staff);
    Carbon::setTestNow(now()->addHour());

    $page = Livewire::test(Counter::class)->call('openBill', $session->bill_id)->call('stop', $session->id)
        ->call('splitByPlayer', 29900)->assertDispatched('toast', kind: 'error', text: 'The bill is now ₹300. Check it again.')
        ->call('splitByPlayer', 30000)->assertSet('sheet', 'split')->assertSeeInOrder(['Player 1', 'Player 2'])->assertSee('₹120')->assertSee('₹180')
        ->call('undoSplit')->assertSet('sheet', 'bill')->assertSee('How are they paying?')
        ->call('splitByPlayer', 30000)->assertSee('Two still to pay');

    $shares = $session->bill->shares()->get();
    $page->call('payShare', $shares[0]->id, 'cash', 12000)->call('payShare', $shares[1]->id, 'upi', 18000)->assertSee('All paid');
    expect($shares->map->fresh()->map(fn (Bill $b) => [$b->customer_name, $b->status, $b->total_paise])->all())
        ->toBe([['Player 1', Bill::PAID, 12000], ['Player 2', Bill::PAID, 18000]])
        ->and($session->bill->fresh()->status)->toBe(Bill::SPLIT)->and($session->players()->count())->toBe(2);
});

it('offers no split for one player or a café bill', function () {
    $alone = app(StartMatch::class)->handle(station('PS5 1'), $this->staff, new MatchStart(match: 'non_members', mode: PlayerMode::Single));
    Carbon::setTestNow(now()->addHour());
    Livewire::test(Counter::class)->call('openBill', $alone->bill_id)->call('stop', $alone->id)
        ->assertSee('Paid in full by')->assertDontSee('How are they paying?')->assertDontSee('Split by player');

    $cafe = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    app(AddMenuItem::class)->handle($cafe, $this->chai, $this->staff);
    Livewire::test(Counter::class)->call('openBill', $cafe->id)->assertSee('Paid in full by')
        ->call('splitByPlayer', 6000)->assertDispatched('toast', kind: 'error', text: 'This bill can’t be split by player.');
});

it('can still pick the members after an item went to Player 2', function () {
    $session = app(StartMatch::class)->handle(station('Pool 1'), $this->staff, new MatchStart(match: 'non_members'));
    app(AddMenuItem::class)->handle($session->bill, $this->chai, $this->staff, playerId: '2');

    Livewire::test(Counter::class)->call('openManage', station('Pool 1')->id)->call('editPlayers')->assertSet('players', [null, null])
        ->call('choosePlayer', $this->arjun->id)->call('chooseGuest')->call('startMembers');
    expect($session->fresh()->playersLabel())->toBe('Arjun v Guest')->and(itemsByPosition($session->fresh()))->toBe([[2, 1]]);
});

it('tells two guests apart', function () {
    $session = liveMatch([$this->arjun->id, null, $this->rohan->id, null]);

    Livewire::test(Counter::class)->call('openBill', $session->bill_id)->call('addItem', $this->chai->id)
        ->assertSeeInOrder(['Arjun', 'Guest 1', 'Rohan', 'Guest 2']);
});

it('keeps items with their player when the players change', function () {
    $session = liveMatch([$this->arjun->id, $this->rohan->id]);
    foreach ($session->players as $player) {
        app(AddMenuItem::class)->handle($session->bill, $this->chai, $this->staff, playerId: $player->id);
    }
    app(MatchPlayers::class)->set($session, [$this->priya->id, $this->arjun->id], $this->staff);

    // Arjun is second now; Rohan left, so his is shared.
    expect(itemsByPosition($session))->toBe([[2, 1], [null, 1]]);
});

it('refuses a player from another table', function () {
    $session = liveMatch([$this->arjun->id, $this->rohan->id]);
    $other = app(StartMatch::class)->handle(station('Pool 1'), $this->staff, new MatchStart(match: 'members', players: [$this->priya->id, null]));

    expect(fn () => app(AddMenuItem::class)->handle($session->bill, $this->chai, $this->staff, playerId: $other->players[0]->id))
        ->toThrow(CounterException::class, 'The players have changed.');
});

it('sends the kitchen one row for the same item', function () {
    fakePrinters();
    pcState();
    (new PrinterSettings)->set('kitchen', 'Kitchen-80');
    $session = liveMatch([$this->arjun->id, $this->rohan->id]);
    foreach ($session->players as $player) {
        app(AddMenuItem::class)->handle($session->bill, $this->chai, $this->staff, playerId: $player->id);
    }
    Livewire::test(Counter::class)->call('openBill', $session->bill_id)->call('sendToKitchen');

    expect(KitchenSlip::sole()->items)->toBe([['qty' => 2, 'name' => 'Masala chai']]);
});
