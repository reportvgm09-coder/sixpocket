<?php

use App\Counter\StartSession;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Customer;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\PlaySession;
use App\Models\Station;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ClubSetupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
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
        'code' => 'SP-'.strtoupper(Str::random(4)), 'source' => 'online',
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
