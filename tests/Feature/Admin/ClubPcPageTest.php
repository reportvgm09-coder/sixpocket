<?php

use App\Filament\Pages\ClubPc;
use App\Filament\Resources\Activity\Pages\ListActivity;
use App\Models\Activity;
use App\Models\Club;
use App\Models\HubPairingCode;
use App\Models\Rate;
use App\Models\Station;
use App\Models\SyncChange;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

it('shows the PC’s status', function () {
    owner();
    giveClubAPc(null, ['name' => 'Counter PC', 'last_seen_at' => now()->subSeconds(8), 'app_version' => '1.0.3', 'pending' => 2]);

    $this->get('/admin/club-pc')->assertOk()
        ->assertSee('Counter PC')->assertSee('1.0.3')
        ->assertSee('2 changes waiting to send')
        ->assertSee('https://github.com/reportvgm09-coder/sixpocket/releases/latest');
});

it('says when there is no PC', function () {
    owner();

    $this->get('/admin/club-pc')->assertOk()->assertSee('No club PC is paired');
});

it('says how many setup changes are waiting for the PC', function () {
    owner();
    $hub = giveClubAPc();
    Rate::first()->update(['paise_per_hour' => 40000]);

    expect($hub->fresh()->waitingForPc())->toBe(1);
    $this->get('/admin/club-pc')->assertSee('1 change waiting for the PC');
});

it('counts only what the PC hasn’t fetched', function () {
    owner();
    $hub = giveClubAPc();
    Rate::first()->update(['paise_per_hour' => 40000]);
    $fetched = SyncChange::max('id');
    Rate::orderByDesc('id')->first()->update(['paise_per_hour' => 30000]);

    $hub->update(['cursor' => $fetched]);

    expect($hub->fresh()->waitingForPc())->toBe(1);
});

it('remembers how far the PC has fetched', function () {
    $hub = giveClubAPc(launchClub());
    $token = 'pc-token-'.str_repeat('x', 30);
    $hub->update(['token_hash' => hash('sha256', $token)]);

    $this->withToken($token)->postJson('/api/hub/sync', ['outbox' => [], 'cursor' => 7, 'pending' => 0, 'app_version' => '9.9.9'])->assertOk();

    expect($hub->fresh()->cursor)->toBe(7);
});

it('gives a pairing code', function () {
    owner();

    Livewire::test(ClubPc::class)
        ->callAction('pair')
        ->assertSee('Valid for 15 minutes');

    expect(HubPairingCode::count())->toBe(1)
        ->and(Activity::where('action', 'hub.pairing_code')->exists())->toBeTrue();
});

it('warns before replacing a PC that may still have changes, then pairs on confirmation', function () {
    owner();
    giveClubAPc(null, ['pending' => 3, 'last_seen_at' => now()]);

    Livewire::test(ClubPc::class)
        ->mountAction('pair')
        ->assertMountedActionModalSee('The old PC still has 3 changes to send. Pairing now loses them.')
        ->callMountedAction()
        ->assertHasActionErrors(['force']);
    expect(HubPairingCode::count())->toBe(0);

    Livewire::test(ClubPc::class)->callAction('pair', ['force' => true])->assertHasNoActionErrors();
    expect(HubPairingCode::count())->toBe(1);
});

it('disconnects the PC so the website counter takes over', function () {
    owner();
    giveClubAPc(null, ['pending' => 0, 'last_seen_at' => now()->subHour()]);

    Livewire::test(ClubPc::class)->callAction('disconnect')->assertHasNoActionErrors();

    expect(Club::current()->fresh()->hasHub())->toBeFalse()
        ->and(Activity::where('action', 'hub.disconnected')->exists())->toBeTrue();
});

it('lists the activity log, newest first, read only', function () {
    owner();
    $staff = User::factory()->staff(Club::current())->create(['name' => 'Ravi']);
    $bill = nextPaidBill();
    $older = Activity::create(['club_id' => Club::current()->id, 'user_id' => $staff->id, 'action' => 'station.blocked', 'subject_type' => (new Station)->getMorphClass(), 'subject_id' => station('Snooker 1')->id, 'created_at' => now()->subHours(3)]);
    $newer = Activity::where('action', 'bill.paid')->first();

    Livewire::test(ListActivity::class)
        ->assertCanSeeTableRecords([$newer, $older], inOrder: true)
        ->assertSee('Ravi')
        ->assertSee($bill->invoice_number)
        ->assertSee('Snooker 1')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($newer))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($newer));
});

it('filters the activity log by login', function () {
    owner();
    $ravi = User::factory()->staff(Club::current())->create(['name' => 'Ravi']);
    $meena = User::factory()->staff(Club::current())->create(['name' => 'Meena']);
    $station = station('Snooker 1');
    $byRavi = Activity::create(['club_id' => Club::current()->id, 'user_id' => $ravi->id, 'action' => 'station.blocked', 'subject_type' => $station->getMorphClass(), 'subject_id' => $station->id, 'created_at' => now()]);
    $byMeena = Activity::create(['club_id' => Club::current()->id, 'user_id' => $meena->id, 'action' => 'station.unblocked', 'subject_type' => $station->getMorphClass(), 'subject_id' => $station->id, 'created_at' => now()]);

    Livewire::test(ListActivity::class)
        ->filterTable('user_id', $ravi->id)
        ->assertCanSeeTableRecords([$byRavi])
        ->assertCanNotSeeTableRecords([$byMeena]);
});
