<?php

use App\Booking\BookingException;
use App\Booking\BookingRequest;
use App\Enums\Game;
use App\Hub\HubTransport;
use App\Hub\IssuePairingCode;
use App\Hub\PairHub;
use App\Hub\PhoneBookings;
use App\Livewire\Counter;
use App\Models\Booking;
use App\Models\Club;
use App\Models\OpeningHour;
use App\Models\OutboxEntry;
use App\Models\StationBlock;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Support\DeadTransport;
use Tests\Support\InProcessTransport;
use Tests\Support\LosingTransport;

/**
 * The website and the club PC, paired, with the PC talking through the given
 * transport. 3 PM on Thursday 10 Dec.
 */
function pairedForPhone(HubTransport $transport): void
{
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    test()->staff = pairedPc($transport);
}

/**
 * A caller's booking as the counter on the PC asks for it.
 */
function callerAsks(string $date, string $at, string $station = 'Pool 1', int $minutes = 60): BookingRequest
{
    return new BookingRequest(
        game: Game::Pool,
        stationId: station($station)->id,
        mode: null,
        date: CarbonImmutable::parse($date, 'Asia/Kolkata'),
        startsAt: ist($at),
        minutes: $minutes,
        name: 'Ravi',
        phone: '98765 43210',
        source: Booking::PHONE,
        by: User::find(test()->staff->id),
        requestToken: 'phone-'.$at,
    );
}

function bookOnPc(string $date, string $at, string $station = 'Pool 1', int $minutes = 60): Booking
{
    return onHub(fn () => app(PhoneBookings::class)->create(Club::current(), callerAsks($date, $at, $station, $minutes), now()));
}

function bookingOutbox(): int
{
    return onHub(fn () => OutboxEntry::where('table_name', 'bookings')->count());
}

/**
 * The website alone, with the test database acting as its club PC: the
 * counter on the PC, its link state set directly.
 */
function counterOnPc(bool $online)
{
    Carbon::setTestNow(ist('2026-12-10 20:45'));
    test()->club = readyClub();
    test()->staff = User::factory()->staff(test()->club)->create();
    pcState(['lastContactAt' => $online ? now()->subSeconds(5)->toImmutable() : now()->subMinutes(5)->toImmutable()]);

    return Livewire::actingAs(test()->staff)->test(Counter::class);
}

it('books a caller through the website while online', function () {
    pairedForPhone(new InProcessTransport);

    $booking = bookOnPc('2026-12-11', '2026-12-11 18:00');

    $onWebsite = onCloud(fn () => Booking::find($booking->id));
    expect($onWebsite)->not->toBeNull()
        ->and($onWebsite->code)->toBe($booking->code)
        ->and($onWebsite->source)->toBe('phone')
        ->and($booking->made_offline)->toBeFalse()
        ->and(bookingOutbox())->toBe(0);
});

it('saves a booking for today on the PC when the website cannot be reached', function () {
    pairedForPhone(new InProcessTransport);
    app()->instance(HubTransport::class, new DeadTransport);

    $booking = bookOnPc('2026-12-10', '2026-12-10 21:00');

    expect($booking->made_offline)->toBeTrue()
        ->and(onHub(fn () => OutboxEntry::where('table_name', 'bookings')->where('row_id', $booking->id)->exists()))->toBeTrue()
        ->and(onCloud(fn () => Booking::find($booking->id)))->toBeNull();
});

it('refuses a later day while the website cannot be reached', function () {
    pairedForPhone(new InProcessTransport);
    app()->instance(HubTransport::class, new DeadTransport);

    try {
        bookOnPc('2026-12-11', '2026-12-11 18:00');
        $this->fail('The booking was saved.');
    } catch (BookingException $e) {
        expect($e->reason)->toBe('offline')
            ->and($e->field)->toBe('date')
            ->and($e->getMessage())->toBe("No internet. Bookings for later days need the internet. Note the caller's number and book them when it's back.");
    }

    expect(onHub(fn () => Booking::count()))->toBe(0);
});

it('counts a booking at 12:30 AM as today during the night', function () {
    pairedForPhone(new InProcessTransport);
    // Thursday night runs till 2 AM, so a 12:30 AM hour fits before closing.
    onHub(fn () => OpeningHour::where('weekday', 4)->update(['closes_at' => '02:00']));
    app()->instance(HubTransport::class, new DeadTransport);
    Carbon::setTestNow(ist('2026-12-11 00:10'));

    $booking = bookOnPc('2026-12-10', '2026-12-11 00:30');

    expect($booking->made_offline)->toBeTrue()
        ->and($booking->starts_at->format('Y-m-d H:i'))->toBe('2026-12-11 00:30');
});

it('makes one booking when the answer was lost and it was then saved offline', function () {
    pairedForPhone(new InProcessTransport);
    app()->instance(HubTransport::class, $losing = new LosingTransport);

    $booking = bookOnPc('2026-12-10', '2026-12-10 21:00');
    expect($booking->made_offline)->toBeTrue()
        ->and(onCloud(fn () => Booking::find($booking->id)))->not->toBeNull();

    app()->instance(HubTransport::class, new InProcessTransport);
    syncPc();

    $onWebsite = onCloud(fn () => Booking::where('code', $booking->code)->get());
    expect($onWebsite)->toHaveCount(1)
        ->and($onWebsite[0]->id)->toBe($booking->id)
        ->and($onWebsite[0]->status)->toBe('booked')
        ->and(onCloud(fn () => Booking::count()))->toBe(1)
        ->and(bookingOutbox())->toBe(0);
});

it('greys out later days in the phone sheet while offline', function () {
    counterOnPc(online: false)->call('openPhone')
        ->assertSee('Later days need the internet')
        ->assertSeeHtml('disabled');

    counterOnPc(online: true)->call('openPhone')->assertDontSee('Later days need the internet');
});

it('ends an offline block at closing time', function () {
    $counter = counterOnPc(online: false);

    $counter->call('openBlock', station('Snooker 2')->id)
        ->set('blockReason', 'Cloth repair')
        ->set('blockMinutes', 600)
        ->call('block')
        ->assertDispatched('toast', kind: 'ok', text: 'Blocked until closing (1:00 AM). Longer blocks need the internet.');

    expect(StationBlock::sole()->ends_at->format('Y-m-d H:i'))->toBe('2026-12-11 01:00');

    // open-ended is capped too
    $counter->call('unblock', station('Snooker 2')->id)
        ->call('openBlock', station('Snooker 2')->id)
        ->set('blockReason', 'Cloth repair')
        ->call('block')
        ->assertDispatched('toast', kind: 'ok', text: 'Blocked until closing (1:00 AM). Longer blocks need the internet.');
});

it('keeps a short offline block as asked', function () {
    counterOnPc(online: false)
        ->call('openBlock', station('Snooker 2')->id)
        ->set('blockReason', 'Cloth repair')
        ->set('blockMinutes', 30)
        ->call('block')
        ->assertDispatched('toast', kind: 'ok', text: 'Snooker 2 blocked.');

    expect(StationBlock::sole()->ends_at->format('Y-m-d H:i'))->toBe('2026-12-10 21:15');
});

it('flags two bookings on one table at the same time', function () {
    Carbon::setTestNow(ist('2026-12-10 20:45'));
    $club = readyClub();
    $staff = User::factory()->staff($club)->create();
    $first = bookingAt(station('Pool 1'), '2026-12-10 21:00', phone: '+919800000001');
    $second = bookingAt(station('Pool 1'), '2026-12-10 21:30', phone: '+919800000002');
    bookingAt(station('Pool 1'), '2026-12-10 22:00', status: 'cancelled', phone: '+919800000003');

    $counter = Livewire::actingAs($staff)->test(Counter::class)
        ->assertSee('Double-booked with Amit at 9:30 PM');

    $counter->call('openBooking', $second->id)
        ->assertSee('Double-booked with Amit at 9:00 PM')
        ->assertSee('Move to another table');

    $counter->call('openBookings')->assertSee('Double-booked');
});

it('does not flag bookings that only touch', function () {
    Carbon::setTestNow(ist('2026-12-10 20:45'));
    $club = readyClub();
    $staff = User::factory()->staff($club)->create();
    bookingAt(station('Pool 1'), '2026-12-10 21:00', phone: '+919800000001');
    bookingAt(station('Pool 1'), '2026-12-10 22:00', phone: '+919800000002');

    Livewire::actingAs($staff)->test(Counter::class)->assertDontSee('Double-booked');
});

it('leaves no-shows to the PC for a club with a PC', function () {
    Carbon::setTestNow(ist('2026-12-10 21:30'));
    $club = readyClub();
    app(PairHub::class)->handle(app(IssuePairingCode::class)->handle($club, now()), 'Counter PC', '1.0.0', now());
    $late = bookingAt(station('Pool 1'), '2026-12-10 21:00');

    $this->artisan('bookings:mark-no-shows')->assertSuccessful();

    expect($late->fresh()->status)->toBe('booked');
});

it('marks no-shows for its own club on the PC', function () {
    Carbon::setTestNow(ist('2026-12-10 21:30'));
    readyClub();
    pcState();
    $late = bookingAt(station('Pool 1'), '2026-12-10 21:00');
    OutboxEntry::query()->delete();

    $this->artisan('bookings:mark-no-shows')->assertSuccessful();

    expect($late->fresh()->status)->toBe('no_show')
        ->and(OutboxEntry::where('table_name', 'bookings')->where('row_id', $late->id)->sole()->row['status'])->toBe('no_show');
});
