<?php

use App\Booking\BookingException;
use App\Booking\BookingRequest;
use App\Booking\CreateBooking;
use App\Enums\Game;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Two people booking the same table at once, with real row locks. SQLite
 * locks the whole file, so this needs MySQL or MariaDB (Hostinger's
 * database). Run it with:
 *   DB_CONNECTION=mariadb DB_DATABASE=sixpocket_test ./vendor/bin/pest
 */

function realLocks(): bool
{
    return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
}

beforeEach(function () {
    if (! realLocks()) {
        $this->markTestSkipped('needs MySQL or MariaDB');
    }

    // A second connection only sees committed rows, so this test leaves
    // the transaction every other test runs in, and cleans up after.
    DB::rollBack();
    $this->club = readyClub();
    Carbon::setTestNow(Carbon::parse('2026-12-10 19:00', 'Asia/Kolkata'));
    config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
});

afterEach(function () {
    if (realLocks()) {
        DB::connection('second')->disconnect();
        $this->artisan('migrate:fresh');
    }
});

it('makes a second booking wait for the first one to finish, then tells it the time has gone', function () {
    $snooker2 = station('Snooker 2');

    // Someone else's booking, half made: Snooker 2's row locked, the
    // booking written but not committed.
    $other = DB::connection('second');
    $other->beginTransaction();
    $other->table('stations')->where('id', $snooker2->id)->lockForUpdate()->first();
    $customer = $other->table('customers')->insertGetId(['phone' => '+919800000009', 'name' => 'Rahul', 'created_at' => now(), 'updated_at' => now()]);
    $other->table('bookings')->insert([
        'id' => strtolower((string) Str::ulid()),
        'club_id' => $this->club->id, 'station_id' => $snooker2->id, 'customer_id' => $customer,
        'code' => 'SP-LOCK', 'access_token' => Str::random(40), 'source' => 'online',
        'starts_at' => '2026-12-10 21:00:00', 'ends_at' => '2026-12-10 22:00:00',
        'quoted_paise' => 36000, 'status' => 'booked', 'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    $request = new BookingRequest(
        Game::Snooker, $snooker2->id, null,
        CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-10 21:00'), 60,
        'Amit', '98000 00001',
    );

    expect(fn () => app(CreateBooking::class)->handle($this->club, $request, now()))
        ->toThrow(QueryException::class, 'Lock wait timeout');

    $other->commit();

    expect(fn () => app(CreateBooking::class)->handle($this->club, $request, now()))
        ->toThrow(BookingException::class, 'Someone just booked that time.');
    expect(Booking::count())->toBe(1)
        ->and(Booking::sole()->code)->toBe('SP-LOCK');
});
