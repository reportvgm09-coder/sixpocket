<?php

use App\Counter\AddMenuItem;
use App\Counter\CashDrawer;
use App\Hub\CounterRequests;
use App\Hub\FullRefresh;
use App\Livewire\Counter;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\Club;
use App\Models\CounterRequest;
use App\Models\MenuItem;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->staff = pairedPc(new InProcessTransport);
    $this->club = Club::current();
    $this->staff->update(['name' => 'Asha']);
    menuItem($this->club, 'Masala chai', 60);
    syncPc();
});

function tables(?User $as = null): Testable
{
    return Livewire::actingAs($as ?? test()->staff)->test(Counter::class);
}

/** Lets the club PC look, then the page. */
function answered(Testable $page): Testable
{
    syncPc();

    return $page->call('$refresh');
}

it('starts, stops, splits and takes payment through the PC, for staff and the owner', function (bool $owner) {
    $by = $owner ? User::factory()->owner($this->club)->create() : $this->staff;
    [$arjun, $rohan] = [member('9800000011', 'Arjun'), member('9800000012', 'Rohan')];
    syncPc();
    onHub(fn () => app(FullRefresh::class)->run(now())); // brings the new owner's login

    $page = tables($by)->assertSee('Tables')->call('openStart', station('Pool 2')->id)->call('membersMatch')
        ->call('choosePlayer', $arjun->id)->call('choosePlayer', $rohan->id)->call('startMembers')
        ->assertSee('Asking the club PC');
    answered($page)->assertSet('sheet', null)->assertDontSee('Asking the club PC')->assertDispatched('toast', kind: 'ok', text: 'Pool 2 started · Arjun v Rohan.');

    $session = PlaySession::sole();
    Carbon::setTestNow(now()->addHour());
    syncPc();
    answered($page->call('openBill', $session->bill_id)->call('addItem', MenuItem::sole()->id)->call('addItemFor', $session->players[0]->id))->assertSee('for Arjun');
    answered($page->call('stop', $session->id))->assertSet('sheet', 'who-pays')->assertSee('₹240');
    answered($page->call('togglePaysNow', $session->players[0]->id)->call('confirmWhoPays', 24000))
        ->assertSet('sheet', 'split')->assertSee('One still to pay');

    $share = Bill::where('status', Bill::OPEN)->sole();
    answered($page->call('payShare', $share->id, 'cash', 15000))->assertSee('All paid'); // ₹90 of pool and the chai
    expect($share->fresh()->status)->toBe(Bill::PAID)->and($share->payments()->sole()->user_id)->toBe($by->id);
})->with(['staff' => [false], 'owner' => [true]]);

it('waits for the answer, and can’t be pressed twice', function () {
    $page = tables()->call('openStart', station('Pool 2')->id)->call('startNonMembers')->assertSeeHtml('inert')
        ->call('startNonMembers')->assertDispatched('toast', kind: 'error', text: 'Waiting for the club PC.');
    expect(CounterRequest::count())->toBe(1);

    // Another page of the same person's, or this one loaded again, waits too.
    tables()->assertSee('Asking the club PC')->call('openStart', station('Pool 1')->id)->call('startNonMembers');
    expect(CounterRequest::count())->toBe(1);
    answered($page)->assertDontSeeHtml('inert');
});

it('shows the PC’s refusal as it is', function () {
    $page = tables()->call('openStart', station('Pool 2')->id);
    onHub(fn () => Livewire::actingAs(User::findOrFail($this->staff->id))->test(Counter::class)->call('openStart', station('Pool 2')->id)->call('startNonMembers'));

    answered($page->call('startNonMembers'))->assertDispatched('toast', kind: 'error', text: 'Pool 2 is already playing.');
    expect(PlaySession::count())->toBe(1);
});

it('says to use the counter when the PC never answers', function () {
    $page = tables()->call('openStart', station('Pool 2')->id)->call('startNonMembers');
    Carbon::setTestNow(now()->addSeconds(31));
    $page->call('$refresh')->assertDispatched('toast', kind: 'error', text: 'The club PC isn’t answering. Do it at the counter.');

    syncPc();
    expect(PlaySession::count())->toBe(0);
});

it('doesn’t ask a PC that has been away', function () {
    Carbon::setTestNow(now()->addMinutes(5));
    tables()->assertSee('The club PC isn’t answering')->call('openStart', station('Pool 2')->id)->call('startNonMembers')
        ->assertDispatched('toast', kind: 'error', text: 'The club PC isn’t answering. Do it at the counter.');
    expect(CounterRequest::count())->toBe(0);
});

it('keeps the buttons off for an older app on the PC', function () {
    $this->club->hub->update(['app_version' => '1.0.4']);
    tables()->assertSee('Update the club PC app first.')->assertSeeHtml('disabled')->call('openStart', station('Pool 2')->id)->call('startNonMembers')
        ->assertDispatched('toast', kind: 'error', text: 'Update the club PC app first.');
    expect(CounterRequest::count())->toBe(0);
});

it('offers the ways round a booking, but not moving it', function () {
    bookingAt(station('Pool 2'), '2026-12-10 15:40');
    syncPc();
    $page = tables()->call('openStart', station('Pool 2')->id)->set('expectedMinutes', 60)->call('startNonMembers');
    answered($page)->assertSee('Start until 3:40 PM')->assertSee('Start anyway')->assertDontSee('booking to Pool 1');

    answered($page->call('startUntilClash'))->assertSet('sheet', null);
    expect(PlaySession::sole()->expected_end_at->format('g:i A'))->toBe('3:40 PM');
});

it('skips a booking’s code, logged as from the website', function () {
    bookingAt(station('Pool 2'), '2026-12-10 15:05');
    syncPc();
    answered(tables()->call('openStart', station('Pool 2')->id)->assertSet('sheet', 'code')->call('skipCode')->call('startNonMembers'));

    expect(Activity::where('action', 'booking.code_skipped')->sole())->user_id->toBe($this->staff->id)->data->toMatchArray(['from' => 'website']);
});

it('logs a payment as from the website, and shows its cash in the count by name', function () {
    onHub(fn () => walkInCafe());
    syncPc();
    $bill = Bill::sole();
    answered(tables()->call('openBill', $bill->id)->call('pay', 'cash', 6000))->assertSee('Paid');

    expect(Activity::where('action', 'bill.paid')->sole()->data)->toMatchArray(['from' => 'website'])
        ->and(onHub(fn () => CashDrawer::now(Club::current(), now())))->toMatchArray(['cash_in_paise' => 6000, 'website_cash' => ['Asha' => 6000]]);
    onHub(fn () => Livewire::actingAs(User::findOrFail($this->staff->id))->test(Counter::class)->call('openCash')->assertSee('taken on the website by Asha'));
});

function walkInCafe(): void
{
    $staff = User::findOrFail(test()->staff->id);
    Livewire::actingAs($staff)->test(Counter::class)->call('openCafeBill');
    app(AddMenuItem::class)->handle(Bill::sole(), MenuItem::sole(), $staff);
}

it('leaves printing, the kitchen, cash, moving and blocking to the counter', function () {
    onHub(fn () => walkInCafe());
    syncPc();
    $page = tables()->assertDontSee('Printers')->assertDontSee('Café bill')->assertDontSeeHtml('wire:click="openCash"')->assertDontSeeHtml('openBlock')->assertDontSeeHtml('openPhone');
    $page->call('openBill', Bill::sole()->id)->assertDontSee('Send to kitchen');

    foreach ([['openCafeBill'], ['openBlock', station('Pool 1')->id], ['block'], ['countCash'], ['payOut']] as $call) {
        $page->call(...$call);
    }
    expect(Bill::count())->toBe(1)->and(station('Pool 1')->blocks()->count())->toBe(0)->and(CounterRequest::count())->toBe(0);
});

it('changes the players of a running game', function () {
    [$arjun, $rohan] = [member('9800000011', 'Arjun'), member('9800000012', 'Rohan')];
    answered(tables()->call('openStart', station('Pool 2')->id)->call('startNonMembers'));
    answered(tables()->call('openManage', station('Pool 2')->id)->assertDontSee('Move to')->assertSee('Make it a members match')
        ->call('editPlayers')->call('choosePlayer', $arjun->id)->call('choosePlayer', $rohan->id)->call('startMembers'));

    expect(PlaySession::sole()->playersLabel())->toBe('Arjun v Rohan');
});

it('keeps the PC looking every second while it is open', function () {
    expect(CounterRequests::isWatched($this->club->hub->fresh()))->toBeFalse();
    tables();
    expect(CounterRequests::isWatched($this->club->hub->fresh()))->toBeTrue();
});

it('opens Start or a bill from a link', function () {
    Livewire::actingAs($this->staff)->withQueryParams(['start' => station('Pool 2')->id])->test(Counter::class)->assertSet('sheet', 'match');
    onHub(fn () => walkInCafe());
    syncPc();
    Livewire::actingAs($this->staff)->withQueryParams(['bill' => Bill::sole()->id])->test(Counter::class)->assertSet('sheet', 'bill');
});

it('gives customers and visitors nothing', function () {
    $this->get('/counter')->assertRedirect('/login');
    signInMember();
    $this->get('/counter')->assertRedirect('/login');
    Livewire::actingAs(User::factory()->create())->test(Counter::class)->assertForbidden();
});
