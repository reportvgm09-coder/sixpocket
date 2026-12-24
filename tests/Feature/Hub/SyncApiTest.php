<?php

use App\Booking\LiveFloor;
use App\Counter\AddMenuItem;
use App\Counter\DiscardBill;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\StartSession;
use App\Hub\IssuePairingCode;
use App\Hub\PairHub;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Booking;
use App\Models\Club;
use App\Models\MenuItem;
use App\Models\OutboxEntry;
use App\Models\Payment;
use App\Models\PlaySession;
use App\Models\Rate;
use App\Models\SyncChange;
use App\Models\User;
use App\Sync\SyncRow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
});

/**
 * The launch club with its PC paired. Returns the club and the PC's token.
 *
 * @return array{0: Club, 1: string}
 */
function pairedClub(): array
{
    $club = readyClub();
    $code = app(IssuePairingCode::class)->handle($club, now());

    return [$club, app(PairHub::class)->handle($code, 'Counter PC', '1.0.0', now())['token']];
}

/**
 * A PC database holding the website's reference data, with a staff login
 * made on the website.
 */
function pcWithStaff(): User
{
    $staff = User::factory()->staff(Club::current())->create();
    useHubDatabase();
    copyDownToHub();

    return $staff;
}

/** @return list<array<string, mixed>> */
function pcOutbox(): array
{
    return onHub(fn () => OutboxEntry::orderBy('id')->get()
        ->map(fn (OutboxEntry $e) => $e->only(['id', 'table_name', 'row_id', 'op', 'row']))->all());
}

function sync(string $token, array $outbox = [], array $with = []): TestResponse
{
    return test()->withToken($token)->postJson('/api/hub/sync', $with + [
        'outbox' => $outbox, 'cursor' => 0, 'pending' => 0, 'app_version' => '1.0.0', 'clock' => now()->format('Y-m-d H:i:s'),
    ]);
}

it('sends a new PC its club, staff and the booking window', function () {
    [$club, $token] = pairedClub();
    $staff = User::factory()->staff($club)->create();
    $stranger = User::factory()->staff(Club::factory()->create())->create();
    $yesterday = bookingAt(station('Pool 1'), '2026-12-09 19:00');
    $inAMonth = bookingAt(station('Pool 1'), '2027-01-08 23:30'); // the last day staff can book
    $tooOld = bookingAt(station('Pool 1'), '2026-12-08 19:00');
    $tooFar = bookingAt(station('Pool 1'), '2027-01-10 19:00');
    $yesterday->update(['created_ip' => '203.0.113.9']);

    $snap = $this->withToken($token)->getJson('/api/hub/snapshot')->assertOk()->json();

    $bookingIds = array_column($snap['tables']['bookings'], 'id');
    expect($snap['tables']['stations'])->toHaveCount(6)
        ->and(array_column($snap['tables']['clubs'], 'id'))->toBe([$club->id])
        ->and(array_column($snap['tables']['users'], 'id'))->toContain($staff->id)->not->toContain($stranger->id)
        ->and($bookingIds)->toContain($yesterday->id, $inAMonth->id)->not->toContain($tooOld->id, $tooFar->id)
        ->and($snap['tables']['bookings'][0])->not->toHaveKey('created_ip')->toHaveKey('customer')
        ->and($snap['tables']['users'][0])->not->toHaveKey('remember_token')
        ->and($snap['server_time'])->toBe('2026-12-10 15:00:00')
        ->and($snap['cursor'])->toBe((int) SyncChange::where('club_id', $club->id)->max('id'));
});

it('applies a walk-in the PC sent and shows it on the live map', function () {
    [$club, $token] = pairedClub();
    $staff = pcWithStaff();
    $session = onHub(fn () => app(StartSession::class)->handle(station('Snooker 1'), User::find($staff->id)));

    $res = sync($token, pcOutbox())->assertOk()->json();

    expect($res['applied_up_to'])->toBe(last(pcOutbox())['id'])
        ->and(PlaySession::find($session->id)->bill_id)->toBe($session->bill_id)
        ->and(collect(LiveFloor::for($club, now())['stations'])->firstWhere('id', station('Snooker 1')->id)['state'])->toBe('in_use');
});

it('refuses a row from another club and applies nothing from that batch', function () {
    [, $token] = pairedClub();
    $staff = pcWithStaff();
    onHub(fn () => app(StartSession::class)->handle(station('Snooker 1'), User::find($staff->id)));
    $other = Club::factory()->create();

    $outbox = pcOutbox();
    $outbox[1]['row']['club_id'] = $other->id; // the play session

    sync($token, $outbox)->assertStatus(409)->assertJson(['error' => 'refused', 'entry' => $outbox[1]['id']]);

    expect(Bill::count())->toBe(0)->and(PlaySession::count())->toBe(0);
});

it('refuses a row whose table, staff login or parent bill is not this club\'s', function () {
    [, $token] = pairedClub();
    $staff = pcWithStaff();
    onHub(fn () => app(StartSession::class)->handle(station('Snooker 1'), User::find($staff->id)));
    $stranger = User::factory()->staff(Club::factory()->create())->create();

    $outbox = pcOutbox();
    $wrongUser = $outbox;
    $wrongUser[0]['row']['opened_by'] = $stranger->id;
    sync($token, $wrongUser)->assertStatus(409)->assertJson(['entry' => $outbox[0]['id']]);

    $wrongTable = [['id' => 1, 'table_name' => 'rates', 'row_id' => '1', 'op' => 'upsert', 'row' => ['id' => 1, 'paise_per_hour' => 1]]];
    sync($token, $wrongTable)->assertStatus(409)->assertJson(['entry' => 1]);

    expect(Bill::count())->toBe(0);
});

it('gives an offline booking a new code when the code is taken', function () {
    [$club, $token] = pairedClub();
    pcWithStaff();
    $taken = bookingAt(station('Pool 1'), '2026-12-10 19:00');
    $offline = onHub(fn () => bookingAt(station('Pool 2'), '2026-12-10 21:00', phone: '+919800000003'));
    $outbox = pcOutbox();
    $outbox[array_search('bookings', array_column($outbox, 'table_name'), true)]['row']['code'] = $taken->code;
    SyncChange::query()->delete();

    $res = sync($token, $outbox)->assertOk()->json();

    $stored = Booking::find($offline->id);
    expect($res['recoded'])->toBe([['id' => $offline->id, 'code' => $stored->code]])
        ->and($stored->code)->not->toBe($taken->code)
        ->and($taken->fresh()->station_id)->toBe(station('Pool 1')->id)
        ->and(SyncChange::where('row_id', $offline->id)->exists())->toBeTrue();

    // the PC sends the booking again before it has taken the new code
    $again = sync($token, $outbox)->assertOk()->json();
    expect($again['recoded'])->toBe([['id' => $offline->id, 'code' => $stored->code]])
        ->and(Booking::find($offline->id)->code)->toBe($stored->code);
});

it('logs the booking when the website version wins the merge', function () {
    [$club, $token] = pairedClub();
    $booking = bookingAt(station('Pool 1'), '2026-12-10 14:00');
    $booking->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    SyncChange::query()->delete();

    $row = ['status' => 'no_show'] + SyncRow::snapshot('bookings', $booking->fresh());
    sync($token, [['id' => 7, 'table_name' => 'bookings', 'row_id' => $booking->id, 'op' => 'upsert', 'row' => $row]])->assertOk();

    expect($booking->fresh()->status)->toBe('cancelled')
        ->and(SyncChange::where('row_id', $booking->id)->count())->toBe(1);
});

it('logs nothing when the PC version is what is stored', function () {
    [$club, $token] = pairedClub();
    $booking = bookingAt(station('Pool 1'), '2026-12-10 14:00');
    SyncChange::query()->delete();

    $row = ['status' => 'no_show'] + SyncRow::snapshot('bookings', $booking);
    sync($token, [['id' => 7, 'table_name' => 'bookings', 'row_id' => $booking->id, 'op' => 'upsert', 'row' => $row]])->assertOk();

    expect($booking->fresh()->status)->toBe('no_show')->and(SyncChange::count())->toBe(0);
});

it('marks the PC caught up only when nothing is left to send', function () {
    [$club, $token] = pairedClub();

    Carbon::setTestNow(now()->addMinute());
    sync($token, [], ['pending' => 3])->assertOk();
    expect($club->hub->fresh()->caught_up_at)->toBeNull()
        ->and($club->hub->fresh()->pending)->toBe(3)
        ->and($club->hub->fresh()->last_seen_at->equalTo(now()))->toBeTrue();

    Carbon::setTestNow(now()->addSeconds(5));
    sync($token)->assertOk();
    expect($club->hub->fresh()->caught_up_at->equalTo(now()))->toBeTrue()
        ->and($club->hub->fresh()->pending)->toBe(0);
});

it('uses the website clock, not the PC clock', function () {
    [$club, $token] = pairedClub();

    $res = sync($token, [], ['clock' => now()->addHours(2)->format('Y-m-d H:i:s')])->assertOk()->json();

    expect($club->hub->fresh()->caught_up_at->equalTo(now()))->toBeTrue()
        ->and($club->hub->fresh()->last_seen_at->equalTo(now()))->toBeTrue()
        ->and($res['server_time'])->toBe('2026-12-10 15:00:00');
});

it('leaves the same rows when a batch is sent twice', function () {
    [$club, $token] = pairedClub();
    $soda = menuItem($club, 'Lime soda', 60);
    $staff = pcWithStaff();
    onHub(function () use ($staff, $soda) {
        $by = User::find($staff->id);
        $bill = app(OpenCafeBill::class)->handle(Club::current(), $by);
        app(AddMenuItem::class)->handle($bill, MenuItem::find($soda->id), $by, 1);
        app(PayBill::class)->handle($bill->fresh(), ['cash' => 6000], $by);
    });
    $outbox = pcOutbox();

    sync($token, $outbox)->assertOk();
    $first = Bill::sole()->toArray();
    sync($token, $outbox)->assertOk();

    expect(Bill::count())->toBe(1)
        ->and(Bill::sole()->toArray())->toBe($first)
        ->and(Bill::sole()->status)->toBe('paid')
        ->and(BillLine::count())->toBe(1)
        ->and(Payment::count())->toBe(1)
        ->and(DB::table('invoice_counters')->where('club_id', $club->id)->value('last_number'))->toBe(1);
});

it('removes a bill the PC discarded', function () {
    [, $token] = pairedClub();
    $staff = pcWithStaff();
    onHub(function () use ($staff) {
        $by = User::find($staff->id);
        app(DiscardBill::class)->handle(app(OpenCafeBill::class)->handle(Club::current(), $by), $by);
    });

    sync($token, pcOutbox())->assertOk();

    expect(Bill::count())->toBe(0);
});

it('returns changes after the cursor and re-reads a small overlap', function () {
    [$club, $token] = pairedClub();
    SyncChange::query()->delete();
    $ids = collect(range(1, 60))->map(fn ($i) => SyncChange::create([
        'club_id' => $club->id, 'table_name' => 'bookings', 'row_id' => "gone-{$i}", 'op' => 'upsert', 'created_at' => now(),
    ])->id)->all();
    $booking = bookingAt(station('Pool 1'), '2026-12-10 19:00'); // logs its customer, then itself, with real rows

    $res = sync($token, [], ['cursor' => $ids[54]])->assertOk()->json();

    $seqs = array_column($res['changes'], 'seq');
    expect($seqs)->toBe([...array_slice($ids, 5), $ids[59] + 1, $ids[59] + 2])
        ->and($res['cursor'])->toBe($ids[59] + 2)
        ->and($res['changes'][0])->toMatchArray(['table' => 'bookings', 'op' => 'delete', 'row' => null])
        ->and(last($res['changes']))->toMatchArray(['table' => 'bookings', 'op' => 'upsert', 'row_id' => $booking->id])
        ->and(last($res['changes'])['row']['customer']['phone'])->toBe('+919800000001');
});

it('sends a row changed twice once, at its first place, as it is now', function () {
    [$club, $token] = pairedClub();
    SyncChange::query()->delete();
    $booking = bookingAt(station('Pool 1'), '2026-12-10 19:00');
    $rate = Rate::where('club_id', $club->id)->first();
    $rate->update(['paise_per_hour' => 40000]);
    $booking->update(['status' => 'cancelled', 'cancelled_at' => now()]);

    $changes = sync($token)->assertOk()->json('changes');

    expect(array_column($changes, 'table'))->toBe(['customers', 'bookings', 'rates'])
        ->and($changes[1]['row']['status'])->toBe('cancelled');
});

it('turns away a PC that is too old', function () {
    [, $token] = pairedClub();

    sync($token, [], ['app_version' => '0.9.0'])->assertStatus(426)->assertJson(['error' => 'update_needed', 'message' => 'Update needed']);
});

it('books a caller with the id, code and link token the PC chose', function () {
    [$club, $token] = pairedClub();
    $staff = User::factory()->staff($club)->create();
    $ask = [
        'id' => (string) Str::ulid(), 'code' => 'SP-7KQ2', 'access_token' => Str::random(40), 'request_token' => Str::random(40),
        'game' => 'snooker', 'station' => station('Snooker 2')->id, 'mode' => null,
        'date' => '2026-12-10', 'at' => '2026-12-10 21:00', 'minutes' => 60,
        'name' => 'Rahul', 'phone' => '98765 43210', 'user_id' => $staff->id,
    ];

    $res = $this->withToken($token)->postJson('/api/hub/bookings', $ask)->assertCreated()->json('booking');

    expect($res)->toMatchArray(['id' => $ask['id'], 'code' => 'SP-7KQ2', 'access_token' => $ask['access_token'], 'source' => 'phone', 'created_by' => $staff->id])
        ->and($res['customer']['phone'])->toBe('+919876543210');

    // the answer was lost and the PC asks again
    $this->withToken($token)->postJson('/api/hub/bookings', $ask)->assertCreated()->assertJsonPath('booking.id', $ask['id']);
    expect(Booking::count())->toBe(1);
});

it('says why a phone booking is refused', function () {
    [$club, $token] = pairedClub();
    $staff = User::factory()->staff($club)->create();
    bookingAt(station('Snooker 2'), '2026-12-10 21:00');

    $this->withToken($token)->postJson('/api/hub/bookings', [
        'id' => (string) Str::ulid(), 'code' => 'SP-7KQ2', 'access_token' => Str::random(40), 'request_token' => Str::random(40),
        'game' => 'snooker', 'station' => station('Snooker 2')->id, 'mode' => null,
        'date' => '2026-12-10', 'at' => '2026-12-10 21:00', 'minutes' => 60,
        'name' => 'Rahul', 'phone' => '98765 43210', 'user_id' => $staff->id,
    ])->assertStatus(422)->assertJson(['error' => 'taken', 'message' => 'Someone just booked that time.']);
});

it('refuses a phone booking for someone who is not staff here', function () {
    [, $token] = pairedClub();
    $stranger = User::factory()->staff(Club::factory()->create())->create();

    $this->withToken($token)->postJson('/api/hub/bookings', [
        'id' => (string) Str::ulid(), 'code' => 'SP-7KQ2', 'access_token' => Str::random(40), 'request_token' => Str::random(40),
        'game' => 'snooker', 'station' => station('Snooker 2')->id, 'mode' => null,
        'date' => '2026-12-10', 'at' => '2026-12-10 21:00', 'minutes' => 60,
        'name' => 'Rahul', 'phone' => '98765 43210', 'user_id' => $stranger->id,
    ])->assertForbidden();

    expect(Booking::count())->toBe(0);
});
