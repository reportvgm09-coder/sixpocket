<?php

use App\Counter\AddMenuItem;
use App\Counter\CounterBoard;
use App\Credit\Balance;
use App\Livewire\Counter;
use App\Models\Bill;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 20:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create(['name' => 'Asha']);
    $this->actingAs($this->staff);
    [$this->arjun, $this->rohan, $this->priya] = [member('9800000011', 'Arjun'), member('9800000012', 'Rohan'), member('9800000013', 'Priya')];
    $this->chai = menuItem($this->club, 'Masala chai', 60);
});

/** Arjun & Rohan v Priya & Guest on Pool 2 for an hour with two chai: ₹300, just stopped. */
function stopped(?array $players = null): Testable
{
    $test = test();
    $page = Livewire::test(Counter::class)->call('openStart', station('Pool 2')->id)->call('membersMatch');
    $players ??= [$test->arjun->id, $test->rohan->id, $test->priya->id, 0];
    count($players) === 4 && $page->call('addTwo');
    foreach ($players as $id) {
        $id ? $page->call('choosePlayer', $id) : $page->call('chooseGuest');
    }
    $page->call('startMembers');
    $session = PlaySession::latest('id')->first();
    app(AddMenuItem::class)->handle($session->bill, $test->chai, $test->staff, 2);
    Carbon::setTestNow(now()->addHour());

    return $page->call('openBill', $session->bill_id)->call('stop', $session->id);
}

function playerIds(): array
{
    return PlaySession::latest('id')->first()->players->pluck('id')->all();
}

it('asks who pays after a members match, everyone ticked, with live shares', function () {
    $page = stopped()->assertSet('sheet', 'who-pays')->assertSee('Who pays?')
        ->assertSee('₹300')->assertSee('₹75')->assertSee('Split between 4')
        ->assertSeeInOrder(['Arjun', 'Rohan', 'Priya', 'Guest']);
    [$arjun, $rohan] = playerIds();

    $page->call('togglePayer', $arjun)->assertSee('₹100')->assertSee('Split between 3')
        ->call('togglePayer', $rohan)->assertSee('₹150')->assertSee('Split between 2')
        ->call('togglePayer', playerIds()[3])->assertSee('Priya pays ₹300')
        ->call('togglePayer', playerIds()[2])->assertSee('Choose who pays');
});

it('puts members on their accounts, and lists who still pays', function () {
    $page = stopped()->call('confirmWhoPays', 30000)
        ->assertSet('sheet', 'split')->assertSee('One still to pay')->assertSee('On account')->assertSee('Guest');
    expect(Balance::of($this->club, $this->arjun))->toBe(7500);

    $share = Bill::where('status', Bill::OPEN)->sole();
    $page->call('payShare', $share->id, 'cash', 7500)->assertSee('All paid')
        ->assertDispatched('toast', kind: 'ok', text: 'Paid · '.$share->fresh()->invoice_number);
    expect($share->fresh()->status)->toBe(Bill::PAID);

    // Each bill opens on its own, to print or send.
    $page->call('openBill', $share->id)->assertSet('sheet', 'bill')->assertSee($share->fresh()->invoice_number)->assertSee('WhatsApp');
});

it('lets a member pay now instead, and never offers a guest an account', function () {
    $page = stopped();
    [$arjun, , , $guest] = playerIds();
    $page->call('togglePaysNow', $arjun)->call('togglePaysNow', $guest)->call('confirmWhoPays', 30000)->assertSee('Two still to pay');

    $open = Bill::where('status', Bill::OPEN)->orderBy('id')->get();
    expect($open->pluck('customer_name')->all())->toBe(['Arjun', null]);
    $page->call('payShare', $open[1]->id, 'credit', 7500)
        ->assertDispatched('toast', kind: 'error', text: "Add the customer's mobile number to use credit.");
    $page->call('payShare', $open[0]->id, 'credit', 7500);
    expect(Balance::of($this->club, $this->arjun))->toBe(7500);
});

it('says who is over the limit before staff confirm', function () {
    $this->club->update(['credit_limit_paise' => 7000]);
    stopped()->assertSee('Over the limit: pays now')->call('confirmWhoPays', 30000)->assertSee('4 still to pay');
});

it('gives a café item to the player who had it', function () {
    $page = stopped();
    $chai = Bill::sole()->lines->firstWhere('type', 'cafe');
    $page->set("lineFor.{$chai->id}", playerIds()[3])->assertSee('₹165')->assertSee('₹45')
        ->call('confirmWhoPays', 30000);

    expect(Bill::where('status', Bill::OPEN)->sole()->lines->sum('total_paise'))->toBe(16500);
});

it('says why a share cannot be made', function () {
    $page = stopped([$this->arjun->id, 0]);
    $chai = Bill::sole()->lines->firstWhere('type', 'cafe');
    $page->call('togglePayer', playerIds()[1])->set("lineFor.{$chai->id}", playerIds()[1])
        ->assertSee('Arjun pays ₹300'); // nobody else pays, so it is all theirs
});

it('gives it all to one player', function () {
    $page = stopped();
    foreach ([0, 2, 3] as $i) {
        $page->call('togglePayer', playerIds()[$i]);
    }
    $page->call('confirmWhoPays', 30000)->assertSet('sheet', 'bill')->assertSee('On credit');

    expect(Balance::of($this->club, $this->rohan))->toBe(30000)->and(Bill::count())->toBe(1);
});

it('lets one guest pay it all now', function () {
    $page = stopped([$this->arjun->id, 0]);
    $page->call('togglePayer', playerIds()[0])->assertSee('Guest pays ₹300')->call('confirmWhoPays', 30000)
        ->assertSet('sheet', 'bill')->assertSee('Paid in full by')
        ->call('pay', 'upi', 30000);

    expect(Bill::sole()->status)->toBe(Bill::PAID);
});

it('shows who has to pay in Open bills, and reopens it there', function () {
    stopped()->call('confirmWhoPays', 30000);
    $share = Bill::where('status', Bill::OPEN)->sole();

    Livewire::test(Counter::class)->call('openBills')->assertSee('Pool 2 · Guest')->assertSee('To pay now')
        ->call('openBill', $share->id)->assertSet('sheet', 'split')->assertSee('One still to pay');
});

it('comes back to Who pays when nobody was chosen yet', function () {
    stopped();
    Livewire::test(Counter::class)->call('openBill', Bill::sole()->id)->assertSet('sheet', 'who-pays')
        ->call('editBill')->assertSet('sheet', 'bill')->assertSee('Masala chai')->assertDontSee('Paid in full by')->assertSee('Who pays?');
});

it('refuses when the bill changed since', function () {
    $page = stopped();
    app(AddMenuItem::class)->handle(Bill::sole(), $this->chai, $this->staff);
    $page->call('confirmWhoPays', 30000)->assertDispatched('toast', kind: 'error', text: 'The bill is now ₹360. Check it again.')
        ->assertSet('sheet', 'who-pays');
});

it('undoes a split nobody has paid', function () {
    $page = stopped([$this->arjun->id, 0]);
    $page->call('togglePaysNow', playerIds()[0])->call('confirmWhoPays', 30000)->assertSee('Undo the split')
        ->call('undoSplit')->assertSet('sheet', 'who-pays');
    expect(Bill::count())->toBe(1);

    $page->call('confirmWhoPays', 30000)->assertDontSee('Undo the split');
});

it('takes a non-members bill to the one who booked, on their account first if a member', function () {
    bookingAt(station('Pool 2'), '2026-12-10 20:10', phone: '+919800000011');
    $page = Livewire::test(Counter::class)->call('openStart', station('Pool 2')->id)->call('skipCode')->call('startNonMembers');
    $session = PlaySession::sole();
    Carbon::setTestNow(now()->addHour());
    $page->call('openBill', $session->bill_id)->call('stop', $session->id)->assertSet('sheet', 'bill')
        ->call('payAsOne')->assertSee('Put on Arjun’s account')->assertSee('Cash')->call('pay', 'credit', 18000);

    expect(Balance::of($this->club, $this->arjun))->toBe(18000);
});

it('says how and by whom a bill was already paid', function () {
    $page = stopped([$this->arjun->id, 0])->call('confirmWhoPays', 30000);
    $share = Bill::where('status', Bill::OPEN)->sole();
    $page->call('payShare', $share->id, 'cash', 15000)->call('payShare', $share->id, 'upi', 15000)
        ->assertDispatched('toast', kind: 'error', text: 'This bill has already been paid: Cash, taken by Asha.');
});

it('labels the board with the players', function () {
    Livewire::test(Counter::class)->call('openStart', station('Pool 1')->id)->call('membersMatch')
        ->call('choosePlayer', $this->arjun->id)->call('chooseGuest')->call('startMembers');

    expect(collect(CounterBoard::for($this->club, now())['stations'])->firstWhere('name', 'Pool 1')['session']['players'])->toBe('Arjun v Guest');
});
