<?php

use App\Booking\BookingRequest;
use App\Booking\CreateBooking;
use App\Counter\AddMenuItem;
use App\Counter\BlockStation;
use App\Counter\CounterException;
use App\Counter\DiscardBill;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\StartSession;
use App\Enums\Game;
use App\Models\Club;
use App\Models\Hub;
use App\Models\OutboxEntry;
use App\Models\Rate;
use App\Models\SyncChange;
use App\Models\User;
use App\Sync\SyncRow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
});

function giveClubAPc(Club $club): Hub
{
    // in touch, so the website keeps taking today's bookings
    return Hub::create(['club_id' => $club->id, 'name' => 'Counter PC', 'token_hash' => hash('sha256', Str::random(64)), 'app_version' => '1.0.0', 'caught_up_at' => now()]);
}

function onlineBooking(Club $club, string $station = 'Snooker 2', string $at = '2026-12-10 21:00')
{
    return app(CreateBooking::class)->handle($club, new BookingRequest(
        game: Game::Snooker, stationId: station($station)->id, mode: null,
        date: ist('2026-12-10'), startsAt: ist($at), minutes: 60,
        name: 'Rahul', phone: '98765 43210', source: 'online', by: null, ip: '203.0.113.9', requestToken: null,
    ), now());
}

it('records a walk-in on the PC in the outbox, bill first', function () {
    config(['sixpocket.mode' => 'hub']);

    $session = walkInAt(station('Snooker 1'), '2026-12-10 15:00');

    expect(OutboxEntry::orderBy('id')->pluck('table_name')->all())
        ->toBe(['bills', 'play_sessions', 'session_segments', 'activity_log']);

    $entry = OutboxEntry::where('table_name', 'play_sessions')->sole();
    expect($entry->op)->toBe('upsert')
        ->and($entry->row_id)->toBe($session->id)
        ->and($entry->row['bill_id'])->toBe($session->bill_id)
        ->and(SyncChange::count())->toBe(0);
});

it('records a discarded bill as a deletion', function () {
    config(['sixpocket.mode' => 'hub']);

    $bill = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    app(DiscardBill::class)->handle($bill, $this->staff);

    $deletion = OutboxEntry::where('op', 'delete')->sole();
    expect($deletion->table_name)->toBe('bills')
        ->and($deletion->row_id)->toBe($bill->id)
        ->and($deletion->row)->toBeNull();
});

it('records the invoice counter when a bill is paid on the PC', function () {
    config(['sixpocket.mode' => 'hub']);

    $bill = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    app(AddMenuItem::class)->handle($bill, menuItem($this->club, 'Lime soda', 60), $this->staff, 1);
    app(PayBill::class)->handle($bill->fresh(), ['cash' => 6000], $this->staff);

    $counter = OutboxEntry::where('table_name', 'invoice_counters')->sole();
    expect($counter->row)->toMatchArray(['club_id' => $this->club->id, 'last_number' => 1])
        ->and(OutboxEntry::where('table_name', 'payments')->count())->toBe(1);
});

it('records nothing when an action fails', function () {
    config(['sixpocket.mode' => 'hub']);
    app(BlockStation::class)->handle(station('Snooker 1'), $this->staff, 'Cloth being brushed', null);
    $before = OutboxEntry::count();

    expect(fn () => app(StartSession::class)->handle(station('Snooker 1'), $this->staff))->toThrow(CounterException::class)
        ->and(OutboxEntry::count())->toBe($before);
});

it('records nothing when a save changes nothing', function () {
    config(['sixpocket.mode' => 'hub']);
    $session = walkInAt(station('Snooker 1'), '2026-12-10 15:00');
    $before = OutboxEntry::count();

    $session->fresh()->save();

    expect(OutboxEntry::count())->toBe($before);
});

it('logs an online booking for a club with a PC, and nothing for a club without one', function () {
    onlineBooking($this->club);
    expect(SyncChange::count())->toBe(0);

    giveClubAPc($this->club);
    $booking = onlineBooking($this->club, at: '2026-12-10 22:00');

    $change = SyncChange::sole();
    expect($change->only(['club_id', 'table_name', 'row_id', 'op']))
        ->toBe(['club_id' => $this->club->id, 'table_name' => 'bookings', 'row_id' => $booking->id, 'op' => 'upsert'])
        ->and(OutboxEntry::count())->toBe(0);
});

it('logs a rate change for a club with a PC', function () {
    giveClubAPc($this->club);

    $rate = Rate::where('club_id', $this->club->id)->first();
    $rate->update(['paise_per_hour' => $rate->paise_per_hour + 1000]);

    expect(SyncChange::sole()->only(['club_id', 'table_name', 'row_id', 'op']))
        ->toBe(['club_id' => $this->club->id, 'table_name' => 'rates', 'row_id' => (string) $rate->id, 'op' => 'upsert']);
});

it('logs a staff login for every club it belongs to that has a PC', function () {
    $other = Club::factory()->create();
    giveClubAPc($other);
    $this->staff->clubs()->attach($other, ['role' => 'staff']);

    $this->staff->update(['name' => 'Ravi']);
    expect(SyncChange::pluck('club_id')->all())->toBe([$other->id]);

    // signing in with "keep me signed in" only changes a token that never travels
    $this->staff->update(['remember_token' => 'abc']);
    expect(SyncChange::count())->toBe(1);
});

it('logs the club itself under its own id', function () {
    giveClubAPc($this->club);

    $this->club->update(['phone' => '+912200000000']);

    expect(SyncChange::sole()->only(['club_id', 'table_name']))->toBe(['club_id' => $this->club->id, 'table_name' => 'clubs']);
});

it('records nothing when a synced row is applied', function () {
    giveClubAPc($this->club);
    $booking = bookingAt(station('Pool 1'), '2026-12-10 19:00');
    SyncChange::query()->delete();
    $snap = SyncRow::snapshot('bookings', $booking);
    $rate = (array) DB::table('rates')->first();

    SyncRow::apply('bookings', ['status' => 'cancelled'] + $snap, true);
    SyncRow::apply('rates', $rate, true);
    config(['sixpocket.mode' => 'hub']);
    SyncRow::apply('bookings', ['status' => 'checked_in'] + $snap, false);
    SyncRow::delete('bills', 'nothing-here');

    expect(SyncChange::count())->toBe(0)->and(OutboxEntry::count())->toBe(0);
});
