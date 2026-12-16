<?php

use App\Counter\OpenCafeBill;
use App\Models\Bill;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Customer;
use App\Models\User;
use App\Sync\SyncRow;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->club = onCloud(fn () => readyClub());
    copyDownToHub();
});

/**
 * A staff login made on the website and copied down to the PC.
 */
function staffOnBoth(): User
{
    $user = onCloud(fn () => User::factory()->staff(Club::current())->create());
    $rows = onCloud(fn () => [
        SyncRow::snapshot('users', $user),
        SyncRow::snapshot('club_user', (array) DB::table('club_user')->where('user_id', $user->id)->first()),
    ]);
    onHub(function () use ($rows) {
        SyncRow::apply('users', $rows[0], false);
        SyncRow::apply('club_user', $rows[1], false);
    });

    return $user;
}

it('sends a booking to the PC with its customer by phone and no-show count', function () {
    $booking = onCloud(function () {
        bookingAt(station('Pool 2'), '2026-12-08 19:00', status: 'no_show', phone: '+919800000001');

        return bookingAt(station('Pool 1'), '2026-12-10 19:00', phone: '+919800000001');
    });

    $snap = onCloud(fn () => SyncRow::snapshot('bookings', $booking));

    expect($snap)->not->toHaveKey('customer_id')->not->toHaveKey('created_ip')
        ->and($snap['id'])->toBe($booking->id)
        ->and($snap['customer'])->toMatchArray(['phone' => '+919800000001', 'name' => 'Amit', 'no_shows' => 1]);

    onHub(function () use ($snap, $booking) {
        // a customer the PC already knows by another id
        Customer::create(['phone' => '+919811111111', 'name' => 'Someone else']);

        SyncRow::apply('bookings', $snap, false);

        $copy = Booking::find($booking->id);
        expect($copy->customer->phone)->toBe('+919800000001')
            ->and($copy->customer->no_shows)->toBe(1)
            ->and($copy->code)->toBe($booking->code)
            ->and($copy->starts_at->format('Y-m-d H:i'))->toBe('2026-12-10 19:00');
    });
});

it('keeps the website in charge of blocking a number and counting no-shows', function () {
    onCloud(fn () => Customer::create(['phone' => '+919800000002', 'name' => 'Ravi', 'blocked_at' => now()]));

    $booking = onHub(fn () => bookingAt(station('Pool 1'), '2026-12-10 19:00', phone: '+919800000002'));
    $snap = onHub(function () use ($booking) {
        Customer::where('phone', '+919800000002')->update(['name' => 'Ravi K', 'no_shows' => 4]);

        return SyncRow::snapshot('bookings', $booking->fresh());
    });

    expect($snap['customer']['no_shows'])->toBe(4);

    onCloud(function () use ($snap) {
        SyncRow::apply('bookings', $snap, true);
        $customer = Customer::where('phone', '+919800000002')->sole();
        expect($customer->name)->toBe('Ravi K')
            ->and($customer->blocked_at)->not->toBeNull()
            ->and($customer->no_shows)->toBe(0);
    });
});

it('leaves the same rows when a row is applied twice', function () {
    $booking = onCloud(fn () => bookingAt(station('Pool 1'), '2026-12-10 19:00'));
    $snap = onCloud(fn () => SyncRow::snapshot('bookings', $booking));

    onHub(function () use ($snap) {
        $first = SyncRow::apply('bookings', $snap, false);
        $second = SyncRow::apply('bookings', $snap, false);

        expect($second)->toBe($first)
            ->and(Booking::count())->toBe(1)
            ->and(Customer::count())->toBe(1);
    });
});

it('merges a booking both sides changed', function () {
    $booking = onCloud(fn () => bookingAt(station('Pool 1'), '2026-12-10 19:00'));
    onHub(fn () => SyncRow::apply('bookings', onCloud(fn () => SyncRow::snapshot('bookings', $booking)), false));

    // the customer cancels online while the PC moves the booking and checks it in
    onCloud(fn () => $booking->fresh()->update(['status' => 'cancelled', 'cancelled_at' => now()]));
    $pc = onHub(function () use ($booking) {
        Booking::whereKey($booking->id)->update(['station_id' => station('Pool 2')->id, 'status' => 'checked_in', 'checked_in_at' => now()]);

        return SyncRow::snapshot('bookings', Booking::find($booking->id));
    });

    $stored = onCloud(fn () => SyncRow::apply('bookings', $pc, true));

    expect($stored)->toMatchArray(['status' => 'checked_in', 'cancelled_at' => null, 'station_id' => station('Pool 2')->id]);
});

it('removes a deleted row', function () {
    $staff = staffOnBoth();
    $bill = onHub(fn () => app(OpenCafeBill::class)->handle(Club::current(), $staff));
    $snap = onHub(fn () => SyncRow::snapshot('bills', $bill));

    onCloud(function () use ($snap, $bill) {
        SyncRow::apply('bills', $snap, true);
        expect(Bill::find($bill->id))->not->toBeNull()
            ->and(Bill::find($bill->id)->access_token)->toBe($bill->access_token);

        SyncRow::delete('bills', $bill->id);
        expect(Bill::find($bill->id))->toBeNull();
    });
});

it('keeps the higher invoice number', function () {
    onCloud(fn () => DB::table('invoice_counters')->insert(['club_id' => $this->club->id, 'financial_year' => '2627', 'last_number' => 12]));
    $incoming = fn (int $n) => ['id' => 99, 'club_id' => $this->club->id, 'financial_year' => '2627', 'last_number' => $n, 'created_at' => null, 'updated_at' => null];

    onCloud(function () use ($incoming) {
        expect(SyncRow::apply('invoice_counters', $incoming(9), true)['last_number'])->toBe(12)
            ->and(SyncRow::apply('invoice_counters', $incoming(15), true)['last_number'])->toBe(15)
            ->and(DB::table('invoice_counters')->count())->toBe(1);

        SyncRow::apply('invoice_counters', ['financial_year' => '2728', 'last_number' => 3] + $incoming(3), true);
        expect(DB::table('invoice_counters')->where('financial_year', '2728')->value('last_number'))->toBe(3);
    });
});

it('never sends remember-me tokens', function () {
    $user = onCloud(fn () => User::factory()->staff(Club::current())->create(['remember_token' => 'secret-remember-token']));

    $snap = onCloud(fn () => SyncRow::snapshot('users', $user));

    expect($snap)->not->toHaveKey('remember_token')
        ->and($snap)->toHaveKey('password')
        ->and(json_encode($snap))->not->toContain('secret-remember-token');
});

it('copies staff logins down with their club role', function () {
    $user = staffOnBoth();

    onHub(fn () => expect(User::find($user->id)->roleIn(Club::current()))->not->toBeNull()
        ->and(User::find($user->id)->password)->toBe($user->password));
});

it('never overwrites a different booking that shares a code', function () {
    $mine = onCloud(fn () => bookingAt(station('Pool 1'), '2026-12-10 19:00'));
    $other = onHub(fn () => bookingAt(station('Pool 2'), '2026-12-10 21:00', phone: '+919800000003'));
    $snap = onHub(fn () => ['code' => $mine->code] + SyncRow::snapshot('bookings', $other));

    onCloud(function () use ($snap, $mine) {
        expect(fn () => SyncRow::apply('bookings', $snap, true))->toThrow(QueryException::class)
            ->and(Booking::find($mine->id)->station_id)->toBe(station('Pool 1')->id)
            ->and(Booking::count())->toBe(1);
    });
});

it('takes a booking whose play session and staff login the PC never had', function () {
    $booking = onCloud(function () {
        $session = walkInAt(station('Pool 1'), '2026-12-10 13:00');
        $gone = User::factory()->create(); // not a member of the club, so never copied down
        $booking = bookingAt(station('Pool 1'), '2026-12-10 13:00', status: 'completed');
        $booking->update(['play_session_id' => $session->id, 'created_by' => $gone->id, 'checked_in_at' => now()]);

        return $booking;
    });
    $snap = onCloud(fn () => SyncRow::snapshot('bookings', $booking->fresh()));

    $stored = onHub(fn () => SyncRow::apply('bookings', $snap, false));

    expect($stored)->toMatchArray(['status' => 'completed', 'play_session_id' => null, 'created_by' => null])
        ->and($stored['checked_in_at'])->not->toBeNull();
});
