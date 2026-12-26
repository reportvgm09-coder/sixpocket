<?php

use App\Counter\CheckInBooking;
use App\Counter\MoveSession;
use App\Counter\StopSession;
use App\Lights\WantedLights;
use App\Models\Club;
use App\Models\LightBoard;
use App\Models\LightChannel;
use App\Models\Station;
use App\Models\User;
use App\Sync\SyncTables;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
});

function isLit(string $station): bool
{
    return WantedLights::isOn(LightChannel::where('station_id', station($station)->id)->firstOrFail(), now());
}

test('a light is on while its table is played on, and off once the clock stops', function () {
    $staff = User::factory()->staff(readyClub())->create();
    lightsOn(['Snooker 1' => 1, 'Snooker 2' => 3]);
    expect(isLit('Snooker 1'))->toBeFalse();

    $session = walkInAt(station('Snooker 1'), '2026-12-10 14:30', '2026-12-10 14:45');
    // past its expected end, and still on
    expect(isLit('Snooker 1'))->toBeTrue()->and(isLit('Snooker 2'))->toBeFalse();

    $bill = app(StopSession::class)->handle($session, $staff);
    expect($bill->status)->toBe('open')->and(isLit('Snooker 1'))->toBeFalse();
});

test('checking in a booking lights its table, and a move takes the light along', function () {
    $staff = User::factory()->staff(readyClub())->create();
    lightsOn(['Snooker 1' => 1, 'Snooker 2' => 3]);

    $session = app(CheckInBooking::class)->handle(bookingAt(station('Snooker 1'), '2026-12-10 15:00'), $staff, now());
    expect(isLit('Snooker 1'))->toBeTrue();

    app(MoveSession::class)->handle($session, station('Snooker 2'), $staff);
    expect(isLit('Snooker 1'))->toBeFalse()->and(isLit('Snooker 2'))->toBeTrue();
});

test('a light put on by hand or for a test goes off at its time', function (string $column) {
    readyClub();
    lightsOn(['Pool 1' => 4]);
    LightChannel::query()->update([$column => now()->addSeconds(3)]);

    expect(isLit('Pool 1'))->toBeTrue();
    $this->travel(3)->seconds();
    expect(isLit('Pool 1'))->toBeFalse();
})->with(['hand_until', 'test_until']);

test('two tables cannot share a relay', function () {
    readyClub();
    lightsOn(['Pool 1' => 4]);

    expect(fn () => LightChannel::create([
        'light_board_id' => LightBoard::firstOrFail()->id, 'station_id' => station('Pool 2')->id, 'relay' => 4,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('the relays stay on the PC and survive a full refresh from the website', function () {
    expect(SyncTables::travels('light_boards'))->toBeFalse()->and(SyncTables::travels('light_channels'))->toBeFalse();

    useHubDatabase();
    pairedPc(new InProcessTransport);
    syncPc();
    onHub(fn () => lightsOn(['Snooker 1' => 1]));

    onCloud(fn () => Station::where('name', 'Snooker 1')->firstOrFail()->update(['name' => 'Snooker A']));
    $this->travel(11)->minutes();
    syncPc();

    onHub(function () {
        expect(Club::current()->stations()->where('name', 'Snooker A')->exists())->toBeTrue()
            ->and(LightChannel::firstOrFail()->station->name)->toBe('Snooker A')
            ->and(LightBoard::count())->toBe(1);
    });
    expect(onCloud(fn () => DB::table('light_boards')->count()))->toBe(0);
});
