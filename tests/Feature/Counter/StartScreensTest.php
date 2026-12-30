<?php

use App\Livewire\Counter;
use App\Members\EndMembership;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\PlaySession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 19:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->actingAs($this->staff);
    [$this->arjun, $this->rohan, $this->priya] = [member('9800000011', 'Arjun Rao'), member('9800000012', 'Rohan'), member('9800000013', 'Priya')];
});

function opened(string $station): Testable
{
    return Livewire::test(Counter::class)->call('openStart', station($station)->id);
}

it('asks for the booking code on a booked table', function () {
    $booking = bookingAt(station('Pool 2'), '2026-12-10 19:10');

    $page = opened('Pool 2')->assertSet('sheet', 'code')->assertSee('Ask for the booking code')->assertSee('Skip code')
        ->set('code', 'zzzz')->call('checkCode')
        ->assertDispatched('toast', kind: 'error', text: 'That code isn’t right.')->assertSet('sheet', 'code')
        ->set('code', strtolower(substr($booking->code, 3)))->call('checkCode')
        ->assertSet('sheet', 'match')->assertSee('Members match')->assertSee('Non-members match')->assertSee('8:10 PM')
        ->call('startNonMembers')->assertSet('sheet', null)
        ->assertDispatched('toast', kind: 'ok', text: 'Pool 2 started · Amit.');

    expect(PlaySession::sole())->booking_id->toBe($booking->id)->match_kind->toBe('non_members')
        ->and(Activity::where('action', 'booking.code_skipped')->count())->toBe(0);
    $page->assertDontSee($booking->code);
});

it('lets staff skip the code, and keeps who did', function () {
    bookingAt(station('Pool 2'), '2026-12-10 19:10');
    opened('Pool 2')->call('skipCode')->assertSet('sheet', 'match')->call('startNonMembers');

    expect(PlaySession::count())->toBe(1)
        ->and(Activity::where('action', 'booking.code_skipped')->sole()->user_id)->toBe($this->staff->id);
});

it('goes straight to the kind of match on a free table', function () {
    opened('Pool 1')->assertSet('sheet', 'match')->assertSee('Playing for')->assertSee('I have a booking code')
        ->set('expectedMinutes', 90)->call('startNonMembers');

    expect(PlaySession::sole())->match_kind->toBe('non_members')
        ->expected_end_at->format('H:i')->toBe('20:30');
});

it('takes the code of someone who comes early, with no skip', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-10 21:00');
    opened('Pool 1')->call('askCode')->assertSet('sheet', 'code')->assertDontSee('Skip code')
        ->call('skipCode')->assertSet('sheet', 'code')
        ->set('code', $booking->code)->call('checkCode')->call('startNonMembers');

    expect(PlaySession::sole()->booking_id)->toBe($booking->id);
});

it('fills player 1 from a member’s booking, and starts singles', function () {
    bookingAt(station('Pool 2'), '2026-12-10 19:10', phone: '+919800000011');
    opened('Pool 2')->call('skipCode')->call('membersMatch')->assertSet('sheet', 'players')
        ->assertSee('Arjun Rao')->assertSee('From the booking')
        ->call('startMembers')->assertDispatched('toast', kind: 'error', text: 'Pick player 2, or add a guest.')
        ->set('playerSearch', 'roh')->assertSee('Rohan')->call('choosePlayer', $this->rohan->id)
        ->call('startMembers')->assertDispatched('toast', kind: 'ok', text: 'Pool 2 started · Arjun v Rohan.')
        ->assertSee('Arjun v Rohan');

    expect(PlaySession::sole()->players->pluck('customer_id')->all())->toBe([$this->arjun->id, $this->rohan->id]);
});

it('leaves player 1 empty when a guest booked', function () {
    bookingAt(station('Pool 2'), '2026-12-10 19:10');
    opened('Pool 2')->call('skipCode')->call('membersMatch')
        ->assertSet('players', [null, null])->assertDontSee('From the booking');
});

it('finds members by name or number, and only members', function () {
    Customer::create(['phone' => '+919800000099', 'name' => 'Rohini']);
    opened('Pool 1')->call('membersMatch')
        ->set('playerSearch', '98000 00013')->assertSee('Priya')->assertDontSee('Arjun Rao')
        ->set('playerSearch', 'roh')->assertSee('Rohan')->assertDontSee('Rohini')
        ->set('playerSearch', 'nobody')->assertSee('No member found.');
});

it('makes two teams of two, and goes back to singles', function () {
    $page = opened('Pool 1')->call('membersMatch')
        ->call('choosePlayer', $this->arjun->id)->call('choosePlayer', $this->rohan->id)
        ->assertDontSee('Team A')->call('addTwo')->assertSee('Team A')->assertSee('Team B')
        ->call('startMembers')->assertDispatched('toast', kind: 'error', text: 'Pick player 3, or add a guest.')
        ->call('choosePlayer', $this->priya->id)->call('chooseGuest');
    $page->call('backToTwo')->assertSet('players', [$this->arjun->id, $this->rohan->id])
        ->call('addTwo')->call('choosePlayer', $this->priya->id)->call('chooseGuest')
        ->call('startMembers')->assertDispatched('toast', text: 'Pool 1 started · Arjun & Rohan v Priya & Guest.');

    expect(PlaySession::sole()->players->pluck('team')->all())->toBe(['A', 'A', 'B', 'B']);
});

it('changes a player already picked, and never picks one twice', function () {
    opened('Pool 1')->call('membersMatch')->call('choosePlayer', $this->arjun->id)
        ->call('choosePlayer', $this->arjun->id)->assertDispatched('toast', kind: 'error', text: 'Arjun Rao is already in.')
        ->call('chooseGuest')->call('pickPlace', 0)->call('choosePlayer', $this->priya->id)
        ->assertSet('players', [$this->priya->id, 0]);
});

it('notes a member playing somewhere else', function () {
    opened('Snooker 1')->call('membersMatch')->call('choosePlayer', $this->arjun->id)->call('chooseGuest')->call('startMembers');
    opened('Pool 1')->call('membersMatch')->call('choosePlayer', $this->arjun->id)->assertSee('Playing on Snooker 1 now');
});

it('takes 1 or 2 players on a PS5', function () {
    opened('PS5 1')->call('membersMatch')->assertSet('players', [null])->assertDontSee('Team A')
        ->call('choosePlayer', $this->arjun->id)->call('addOne')->call('chooseGuest')->call('startMembers');
    opened('PS5 2')->set('mode', 'double')->call('startNonMembers');

    expect(PlaySession::all()->map(fn ($s) => $s->segments->first()->mode->value)->all())->toBe(['double', 'double']);
});

it('keeps the clash warning, in either kind of match', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-10 19:40');
    opened('Pool 1')->call('membersMatch')->call('choosePlayer', $this->arjun->id)->call('chooseGuest')
        ->call('startMembers')->assertSee('Amit has booked Pool 1 at 7:40 PM.')->assertSet('sheet', 'players')
        ->call('moveClashAndStart')->assertSet('sheet', null);

    expect(PlaySession::sole()->players)->toHaveCount(2)->and($booking->fresh()->station->name)->toBe('Pool 2');
});

it('will not open Start on a table already playing', function () {
    opened('Pool 1')->call('startNonMembers');
    opened('Pool 1')->assertSet('sheet', null)->assertDispatched('toast', kind: 'error', text: 'Pool 1 is already playing.');
});

it('changes the players while they play', function () {
    opened('Pool 1')->call('membersMatch')->call('choosePlayer', $this->arjun->id)->call('chooseGuest')->call('startMembers');
    Livewire::test(Counter::class)->call('openManage', station('Pool 1')->id)->assertSee('Change players')
        ->call('editPlayers')->assertSet('sheet', 'players')->assertSet('players', [$this->arjun->id, 0])
        ->call('pickPlace', 1)->call('choosePlayer', $this->rohan->id)->call('startMembers')
        ->assertDispatched('toast', kind: 'ok', text: 'Players changed: Arjun v Rohan.');

    expect(PlaySession::sole()->playersLabel())->toBe('Arjun v Rohan');
});

it('says so when a membership ended before the start', function () {
    $page = opened('Pool 1')->call('membersMatch')->call('choosePlayer', $this->arjun->id)->call('chooseGuest');
    app(EndMembership::class)->handle($this->club, $this->arjun, User::factory()->owner($this->club)->create());

    $page->call('startMembers')->assertDispatched('toast', kind: 'error', text: 'Arjun Rao isn’t a member.');
    expect(PlaySession::count())->toBe(0);
});

it('never shows the code, except right after a phone booking', function () {
    $booking = bookingAt(station('Pool 2'), '2026-12-10 19:10');
    Livewire::test(Counter::class)->assertSee('needs code')->assertDontSee($booking->code)
        ->call('openBookings')->assertDontSee($booking->code)
        ->call('openBooking', $booking->id)->assertDontSee($booking->code);

    $page = Livewire::test(Counter::class)->call('openPhone', station('Pool 1')->id)
        ->set('phoneTime', '2026-12-10 21:00')->set('phoneName', 'Dev')->set('phoneNumber', '98000 00001')->call('savePhoneBooking');
    $code = Booking::latest('id')->first()->code;
    $page->assertSee($code)->call('closeSheet')->call('openBookings')->assertDontSee($code);
});

it('starts a late no-show from their booking', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-10 18:50', status: 'no_show');
    Livewire::test(Counter::class)->call('openBooking', $booking->id)->assertSee('arrived')
        ->call('startBooking', $booking->id)->assertSet('sheet', 'code')->call('skipCode')->call('startNonMembers');

    expect($booking->fresh()->status)->toBe('checked_in');
});
