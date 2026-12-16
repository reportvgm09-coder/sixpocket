<?php

use App\Booking\CancelBooking;
use App\Booking\LiveFloor;
use App\Counter\AddMenuItem;
use App\Counter\OpenCafeBill;
use App\Counter\StartSession;
use App\Hub\FullRefresh;
use App\Hub\HubState;
use App\Hub\HubTransport;
use App\Hub\IssuePairingCode;
use App\Hub\PairHub;
use App\Models\Booking;
use App\Models\Club;
use App\Models\MenuItem;
use App\Models\OutboxEntry;
use App\Models\PlaySession;
use App\Models\Rate;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\DeadTransport;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->transport = new InProcessTransport;
    $this->staff = pairedPc($this->transport);
    $this->club = Club::current();
});

function startOnPc(string $station): PlaySession
{
    return onHub(fn () => app(StartSession::class)->handle(station($station), User::find(test()->staff->id)));
}

it('gets a walk-in on the PC to the website', function () {
    $session = startOnPc('Snooker 1');

    $result = syncPc();

    expect($result->online)->toBeTrue()
        ->and($result->pushed)->toBe(4)
        ->and(PlaySession::find($session->id))->not->toBeNull()
        ->and(collect(LiveFloor::for($this->club, now())['stations'])->firstWhere('id', station('Snooker 1')->id)['state'])->toBe('in_use')
        ->and(onHub(fn () => OutboxEntry::count()))->toBe(0)
        ->and($this->club->hub->fresh()->caught_up_at->equalTo(now()))->toBeTrue();
});

it('gets an online booking to the PC on the next cycle', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-10 19:00');

    $result = syncPc();

    expect($result->newOnlineBookings)->toBe(1)
        ->and(onHub(fn () => Booking::find($booking->id)?->code))->toBe($booking->code)
        ->and(syncPc()->newOnlineBookings)->toBe(0); // read again in the overlap, not new
});

it('gets a customer cancel to the PC', function () {
    $booking = bookingAt(station('Pool 1'), '2026-12-10 19:00');
    syncPc();

    app(CancelBooking::class)->handle($booking->fresh(), now());
    syncPc();

    expect(onHub(fn () => Booking::find($booking->id)->status))->toBe('cancelled');
});

it('loses nothing while the website cannot be reached', function () {
    syncPc();
    app()->instance(HubTransport::class, new DeadTransport);
    $session = startOnPc('Snooker 1');

    $result = syncPc();
    expect($result->online)->toBeFalse()
        ->and(onHub(fn () => OutboxEntry::count()))->toBe(4);

    Carbon::setTestNow(now()->addSeconds(16));
    expect(onHub(fn () => HubState::load()->isOnline(now())))->toBeFalse();

    app()->instance(HubTransport::class, $this->transport);
    $back = syncPc();

    $state = onHub(fn () => HubState::load());
    expect($back->online)->toBeTrue()
        ->and(onHub(fn () => OutboxEntry::count()))->toBe(0)
        ->and(PlaySession::find($session->id))->not->toBeNull()
        ->and($state->caughtUpAt->equalTo(now()))->toBeTrue()
        ->and($state->backOnlineAt->equalTo(now()))->toBeTrue()
        ->and($state->backOnlineBookings)->toBe(0)
        ->and($state->isOnline(now()))->toBeTrue();
});

it('drains a long outage in one cycle', function () {
    $soda = menuItem($this->club, 'Lime soda', 60);
    onHub(fn () => app(FullRefresh::class)->run(now()));
    app()->instance(HubTransport::class, new DeadTransport);
    onHub(function () use ($soda) {
        $by = User::find(test()->staff->id);
        $bill = app(OpenCafeBill::class)->handle(Club::current(), $by);
        while (OutboxEntry::count() < 250) {
            app(AddMenuItem::class)->handle($bill->fresh(), MenuItem::find($soda->id), $by, 1);
        }
    });
    $waiting = onHub(fn () => OutboxEntry::count());

    app()->instance(HubTransport::class, $this->transport);
    $result = syncPc();

    expect($result->pushed)->toBe($waiting)
        ->and(onHub(fn () => OutboxEntry::count()))->toBe(0)
        ->and(count(array_filter($this->transport->requests, fn ($r) => $r === 'POST api/hub/sync')))->toBe((int) ceil($waiting / 100))
        ->and($this->club->hub->fresh()->caught_up_at->equalTo(now()))->toBeTrue()
        ->and($this->club->hub->fresh()->pending)->toBe(0);
});

it('keeps a refused entry and shows why', function () {
    startOnPc('Snooker 1');
    $other = Club::factory()->create();
    $entry = onHub(fn () => OutboxEntry::orderBy('id')->first());
    onHub(fn () => $entry->update(['row' => ['club_id' => $other->id] + $entry->row]));

    $result = syncPc();

    expect($result->online)->toBeTrue()
        ->and(onHub(fn () => HubState::load()->stopped))->toBe('The bills row belongs to another club.')
        ->and(onHub(fn () => OutboxEntry::count()))->toBe(4)
        ->and(PlaySession::count())->toBe(0);

    // once the entry is put right, the next cycle goes through and clears the message
    onHub(fn () => $entry->update(['row' => ['club_id' => $this->club->id] + $entry->row]));
    syncPc();
    expect(onHub(fn () => HubState::load()->stopped))->toBeNull()
        ->and(PlaySession::count())->toBe(1);
});

it('stops when the PC has been replaced', function () {
    $code = app(IssuePairingCode::class)->handle($this->club, now(), force: true);
    app(PairHub::class)->handle($code, 'New PC', '1.0.0', now());

    syncPc();

    expect(onHub(fn () => HubState::load()->replaced))->toBeTrue();
    onHub(fn () => $this->get('/login')->assertStatus(409)->assertSee('This PC is no longer the club’s counter'));
});

it('marks an update as needed when the website turns the PC away', function () {
    config(['sixpocket.hub.min_pc_version' => '9.0.0']);

    syncPc();

    expect(onHub(fn () => HubState::load()->updateNeeded))->toBeTrue();
});

it('measures its clock against the website', function () {
    $this->transport->websiteClockAhead = 420;

    syncPc();

    expect(onHub(fn () => HubState::load()->clockOffsetSeconds))->toBe(420);
});

it('drops a rate the website deleted but keeps a booking still waiting to be sent', function () {
    $rate = Rate::where('club_id', $this->club->id)->first();
    DB::table('rates')->where('id', $rate->id)->delete(); // a raw delete: only the full refresh sees it
    $offline = onHub(fn () => bookingAt(station('Pool 2'), '2026-12-10 21:00', phone: '+919800000003'));
    $stale = onHub(function () {
        $booking = bookingAt(station('Pool 1'), '2026-12-11 19:00', phone: '+919800000004');
        OutboxEntry::where('row_id', $booking->id)->delete(); // sent long ago; the website has since lost it

        return $booking;
    });

    onHub(fn () => app(FullRefresh::class)->run(now()));

    onHub(function () use ($rate, $offline, $stale) {
        expect(Rate::find($rate->id))->toBeNull()
            ->and(Booking::find($offline->id))->not->toBeNull()
            ->and(Booking::find($stale->id))->toBeNull()
            ->and(HubState::load()->refreshedAt->equalTo(now()))->toBeTrue();
    });
});

it('runs a full refresh every 10 minutes when nothing is waiting', function () {
    syncPc();
    $before = count($this->transport->requests);

    Carbon::setTestNow(now()->addMinutes(5));
    syncPc();
    expect(array_slice($this->transport->requests, $before))->toBe(['POST api/hub/sync']);

    Carbon::setTestNow(now()->addMinutes(6));
    $before = count($this->transport->requests);
    syncPc();
    expect(array_slice($this->transport->requests, $before))->toBe(['POST api/hub/sync', 'GET api/hub/snapshot']);
});
