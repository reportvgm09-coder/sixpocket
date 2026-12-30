<?php

use App\Billing\BillSummary;
use App\Billing\Discount;
use App\Booking\BookingCode;
use App\Counter\AddMenuItem;
use App\Counter\ApplyDiscount;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Credit\Customers;
use App\Hub\HubState;
use App\Hub\HubTransport;
use App\Hub\IssuePairingCode;
use App\Hub\PairWithWebsite;
use App\Hub\SyncCycle;
use App\Hub\SyncResult;
use App\Lights\RelayBoard;
use App\Members\MakeMember;
use App\Models\Bill;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\Hub;
use App\Models\LightBoard;
use App\Models\LightChannel;
use App\Models\MemberLogin;
use App\Models\Membership;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\PlaySession;
use App\Models\Station;
use App\Models\User;
use App\Printing\Printers;
use App\Sms\Sms;
use App\Sync\SyncRow;
use App\Sync\SyncTables;
use App\WhatsApp\WhatsApp;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Seeders\ClubSetupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FakePrinters;
use Tests\Support\FakeRelayBoards;
use Tests\Support\FakeSms;
use Tests\Support\FakeWhatsApp;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Creates a club and makes it the club this site serves.
 */
function currentClub(): Club
{
    $club = Club::factory()->create();
    config(['sixpocket.club' => $club->slug]);

    return $club;
}

/**
 * The club as it will be at launch, with its GST details filled in:
 * 6 stations, the agreed prices, GST 18% on table time and 5% on café.
 */
function readyClub(): Club
{
    config(['sixpocket.club' => 'six-pocket']);
    test()->seed(ClubSetupSeeder::class);

    $club = Club::current();
    $club->update([
        'legal_name' => 'Six Pocket Test Pvt Ltd', 'gstin' => '27AAAAA0000A1Z5',
        'address' => '1 Test Road, Mumbai', 'state' => 'Maharashtra', 'state_code' => '27',
    ]);
    $club->taxCategories()->where('name', 'Table and gaming time')->update(['rate_bp' => 1800, 'hsn_sac' => '999692']);
    $club->taxCategories()->where('name', 'Café food and drinks')->update(['rate_bp' => 500, 'hsn_sac' => '996331']);

    return $club;
}

function station(string $name): Station
{
    return Station::where('name', $name)->firstOrFail();
}

/**
 * A café item on the club's menu, priced in rupees.
 */
function menuItem(Club $club, string $name, int $rupees, bool $available = true): MenuItem
{
    $category = MenuCategory::firstOrCreate(
        ['club_id' => $club->id, 'name' => 'Drinks'],
        ['tax_category_id' => $club->taxCategories()->where('name', 'Café food and drinks')->value('id')],
    );

    return MenuItem::create([
        'club_id' => $club->id, 'menu_category_id' => $category->id,
        'name' => $name, 'price_paise' => $rupees * 100, 'available' => $available,
    ]);
}

/**
 * A moment in the club's time zone.
 */
function ist(string $when): CarbonImmutable
{
    return CarbonImmutable::parse($when, 'Asia/Kolkata');
}

/**
 * A booking made straight in the database, for setting up a scene.
 */
function bookingAt(Station $station, string $start, int $minutes = 60, string $status = 'booked', string $phone = '+919800000001'): Booking
{
    $customer = Customer::firstOrCreate(['phone' => $phone], ['name' => 'Amit']);
    $starts = ist($start);

    return Booking::create([
        'club_id' => $station->club_id, 'station_id' => $station->id, 'customer_id' => $customer->id,
        'code' => BookingCode::generate(), 'source' => 'online',
        'starts_at' => $starts, 'ends_at' => $starts->addMinutes($minutes),
        'quoted_paise' => 0, 'status' => $status,
    ]);
}

/**
 * A walk-in started at a given time, optionally with an expected end.
 */
function walkInAt(Station $station, string $start, ?string $expectedEnd = null): PlaySession
{
    $now = Carbon::getTestNow();
    Carbon::setTestNow(ist($start));
    $staff = User::factory()->staff(Club::current())->create();
    $session = app(StartSession::class)->handle($station, $staff, null, $expectedEnd ? ist($expectedEnd) : null);
    Carbon::setTestNow($now);

    return $session;
}

/**
 * A second, empty database standing in for the club PC, migrated fresh. Use
 * onHub() and onCloud() to run code against one side or the other.
 */
function useHubDatabase(): void
{
    config(['database.connections.hub' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]]);
    config(['database.cloud_connection' => DB::getDefaultConnection()]);
    DB::purge('hub');
    Artisan::call('migrate', ['--database' => 'hub', '--force' => true]);
}

/**
 * Runs code as the club PC: its database, in hub mode.
 */
function onHub(callable $fn): mixed
{
    return onSide('hub', 'hub', $fn);
}

/**
 * Runs code as the website: the test database, in cloud mode.
 */
function onCloud(callable $fn): mixed
{
    return onSide(config('database.cloud_connection', DB::getDefaultConnection()), 'cloud', $fn);
}

function onSide(string $connection, string $mode, callable $fn): mixed
{
    $previousConnection = DB::getDefaultConnection();
    $previousMode = config('sixpocket.mode');

    DB::setDefaultConnection($connection);
    config(['sixpocket.mode' => $mode]);

    try {
        return $fn();
    } finally {
        DB::setDefaultConnection($previousConnection);
        config(['sixpocket.mode' => $previousMode]);
    }
}

/**
 * Copies the website's reference data (club, staff, stations, prices, menu,
 * hours) down to the PC by id, the way the full refresh does.
 */
function copyDownToHub(): void
{
    $rows = onCloud(fn () => collect(SyncTables::DOWN)->mapWithKeys(fn (string $table) => [
        $table => DB::table($table)->get()->map(fn ($row) => SyncRow::snapshot($table, (array) $row))->all(),
    ])->all());

    onHub(function () use ($rows) {
        foreach ($rows as $table => $list) {
            foreach ($list as $row) {
                SyncRow::apply($table, $row, false);
            }
        }
    });
}

/**
 * The launch club on the website, with a staff login (mobile 91234 56789,
 * password "password") and the club PC paired to it through the given
 * transport. Returns the staff login.
 */
function pairedPc(HubTransport $transport): User
{
    $club = onCloud(fn () => readyClub());
    $staff = onCloud(fn () => User::factory()->staff($club)->create(['phone' => '+919123456789']));
    app()->instance(HubTransport::class, $transport);
    $code = onCloud(fn () => app(IssuePairingCode::class)->handle($club, now()));
    onHub(fn () => app(PairWithWebsite::class)->handle('https://www.sixpocket.in', $code, 'Counter PC'));

    return $staff;
}

/**
 * One sync cycle on the club PC.
 */
function syncPc(): SyncResult
{
    return onHub(fn () => app(SyncCycle::class)->run(now()));
}

/**
 * Makes the test database act as a paired club PC for the current club, with
 * its link state set directly.
 *
 * @param  array<string, mixed>  $set  HubState properties
 */
function pcState(array $set = []): HubState
{
    config(['sixpocket.mode' => 'hub']);
    $state = HubState::load();
    $state->website = 'https://www.sixpocket.in';
    $state->clubId = Club::current()->id;
    $state->lastContactAt = now()->toImmutable();
    $state->refreshedAt = now()->toImmutable();
    foreach ($set as $property => $value) {
        $state->{$property} = $value;
    }
    $state->save();
    if ($state->token() === null) {
        $state->setToken('test-token');
    }

    return $state;
}

/**
 * The owner of the launch club, signed in for the test.
 */
function owner(): User
{
    $owner = User::factory()->owner(launchClub())->create();
    test()->actingAs($owner);

    return $owner;
}

/**
 * Pairs a club PC with the club on the website (the current club when none
 * is given), in touch by default so the website keeps taking today's bookings.
 *
 * @param  array<string, mixed>  $hub  columns to override
 */
function giveClubAPc(?Club $club = null, array $hub = []): Hub
{
    return Hub::create([
        'club_id' => ($club ?? Club::current())->id, 'name' => 'Counter PC',
        'token_hash' => hash('sha256', Str::random(64)), 'app_version' => '1.0.0', 'caught_up_at' => now(),
        ...$hub,
    ]);
}

/**
 * The launch club (readyClub), set up once per test.
 */
function launchClub(): Club
{
    if (Club::query()->where('slug', 'six-pocket')->exists()) {
        config(['sixpocket.club' => 'six-pocket']);

        return Club::current();
    }

    return readyClub();
}

/**
 * A bill paid at the counter through the real billing code: table time on
 * the station (Snooker 1 for 72 minutes by default: ₹432), a ₹120 Club
 * sandwich and ₹52 off for a birthday, ₹500 in all, paid in cash unless
 * other payments are given. With $paidAt the clock is set so it's paid then.
 *
 * @param  array<string, int>|null  $payments  method => paise
 */
function paidBill(?Station $station = null, int $minutes = 72, ?array $payments = null, ?CarbonInterface $paidAt = null): Bill
{
    $club = launchClub();
    $staff = User::factory()->staff($club)->create();
    if ($paidAt) {
        Carbon::setTestNow(CarbonImmutable::instance($paidAt)->subMinutes($minutes));
    }

    $session = app(StartSession::class)->handle($station ?? station('Snooker 1'), $staff);
    test()->travel($minutes)->minutes();
    $bill = app(StopSession::class)->handle($session, $staff);
    app(AddMenuItem::class)->handle($bill, menuItem($club, 'Club sandwich', 120), $staff);
    app(ApplyDiscount::class)->handle($bill, Discount::amount(5200), 'Birthday', $staff);

    return app(PayBill::class)->handle($bill, $payments ?? ['cash' => BillSummary::for($bill->fresh())['total_paise']], $staff);
}

/**
 * A ₹120 café bill (one Club sandwich), paid in cash now.
 */
function nextPaidBill(): Bill
{
    $club = launchClub();
    $staff = User::factory()->staff($club)->create();
    $bill = app(OpenCafeBill::class)->handle($club, $staff);
    app(AddMenuItem::class)->handle($bill, menuItem($club, 'Club sandwich', 120), $staff);

    return app(PayBill::class)->handle($bill, ['cash' => 12000], $staff);
}

/**
 * A café bill with one of the item, paid in cash.
 */
function paidBillWith(MenuItem $item): Bill
{
    $club = launchClub();
    $staff = User::factory()->staff($club)->create();
    $bill = app(OpenCafeBill::class)->handle($club, $staff);
    app(AddMenuItem::class)->handle($bill, $item, $staff);

    return app(PayBill::class)->handle($bill, ['cash' => $item->price_paise], $staff);
}

/**
 * One of the current club's expense categories, by name.
 */
function category(string $name): ExpenseCategory
{
    return ExpenseCategory::where('club_id', Club::current()->id)->where('name', $name)->firstOrFail();
}

function fakePrinters(): FakePrinters
{
    $printers = new FakePrinters;
    app()->instance(Printers::class, $printers);

    return $printers;
}

/**
 * A relay board on the club PC at the given address, with a relay for each
 * named station.
 *
 * @param  array<string, int>  $relays  station name => relay
 */
function lightsOn(array $relays, string $address = '192.168.1.50', string $name = 'Tables board'): LightBoard
{
    $board = LightBoard::create(['name' => $name, 'address' => $address]);
    foreach ($relays as $station => $relay) {
        LightChannel::create(['light_board_id' => $board->id, 'station_id' => station($station)->id, 'relay' => $relay]);
    }

    return $board;
}

function fakeBoards(): FakeRelayBoards
{
    $boards = new FakeRelayBoards;
    app()->instance(RelayBoard::class, $boards);

    return $boards;
}

/**
 * WhatsApp, remembering what it was asked to send.
 */
function fakeWhatsApp(): FakeWhatsApp
{
    $fake = new FakeWhatsApp;
    app()->instance(WhatsApp::class, $fake);

    return $fake;
}

/** The SMS service, remembering the codes it was asked to send. */
function fakeSms(): FakeSms
{
    $fake = new FakeSms;
    app()->instance(Sms::class, $fake);

    return $fake;
}

/** Signs this test's browser in as a member with this number, as the site's cookie does. */
function signInMember(string $phone = '9876543210', string $name = 'Ravi Kumar'): Customer
{
    $club = Club::current();
    $customer = app(Customers::class)->forPhone($phone, $name);
    $membership = app(MakeMember::class)->handle($club, $customer, User::factory()->staff($club)->create());
    $token = Str::random(60);
    MemberLogin::create([
        'membership_id' => $membership->id, 'phone' => $customer->phone, 'token_hash' => hash('sha256', $token),
        'last_seen_at' => now(), 'expires_at' => now()->addDays(90),
    ]);
    test()->withCredentials()->withCookie('member', $token);

    return $customer->fresh();
}

/** Turns every booking message on, from this moment. */
function messagesOn(string ...$except): FakeWhatsApp
{
    foreach (['booked', 'reminder', 'changed', 'cancelled'] as $kind) {
        Club::current()->update(["wa_{$kind}_since" => in_array($kind, $except, true) ? null : now()]);
    }

    return fakeWhatsApp();
}

function sendMessages(): void
{
    test()->artisan('messages:send')->assertSuccessful();
}

/** Makes them a member who can play on credit, up to the club's limit. */
function letPlayOnCredit(Customer $customer, int $limitRupees = 2000): Membership
{
    $club = Club::current();
    $club->update(['credit_limit_paise' => $limitRupees * 100]);
    $membership = Membership::current($club, $customer)
        ?? Membership::create(['club_id' => $club->id, 'customer_id' => $customer->id]);
    $membership->update(['credit' => true]);

    return $membership;
}

/**
 * Someone the club made a member, found by their number.
 */
function member(string $phone, string $name, ?Club $club = null): Customer
{
    $club ??= Club::current();
    $customer = app(Customers::class)->forPhone($phone, $name);
    app(MakeMember::class)->handle($club, $customer, User::query()->first() ?? User::factory()->staff($club)->create());

    return $customer->fresh();
}
