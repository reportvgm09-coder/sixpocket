<?php

use App\Counter\CounterBoard;
use App\Filament\Resources\Rates\Pages\EditRate;
use App\Filament\Resources\Rates\Pages\ListRates;
use App\Filament\Resources\Stations\Pages\CreateStation;
use App\Filament\Resources\Stations\Pages\EditStation;
use App\Filament\Resources\Stations\Pages\ListStations;
use App\Livewire\Counter;
use App\Models\Activity;
use App\Models\Rate;
use App\Models\Station;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

it('lists the four prices in rupees', function () {
    owner();

    Livewire::test(ListRates::class)
        ->assertSee('Snooker')->assertSee('PS5 · 1 player')->assertSee('PS5 · 2 players')
        ->assertSee('₹360')->assertSee('₹250')
        ->assertActionDoesNotExist(TestAction::make('delete')->table(Rate::first()));
});

it('changes a price for tables started after the change', function () {
    owner();
    $running = walkInAt(station('Snooker 1'), '2026-12-10 14:30');

    Livewire::test(EditRate::class, ['record' => Rate::where('game', 'snooker')->first()->getRouteKey()])
        ->fillForm(['rupees_per_hour' => 400])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Rate::where('game', 'snooker')->first()->paise_per_hour)->toBe(40000)
        ->and($running->segments()->first()->rate_paise_per_hour)->toBe(36000);
    $this->get('/book')->assertSee('₹400');
});

it('refuses a price of zero', function () {
    owner();

    Livewire::test(EditRate::class, ['record' => Rate::first()->getRouteKey()])
        ->fillForm(['rupees_per_hour' => 0])
        ->call('save')
        ->assertHasFormErrors(['rupees_per_hour']);
});

it('logs a price change with the owner as the actor', function () {
    $owner = owner();

    Livewire::test(EditRate::class, ['record' => Rate::where('game', 'pool')->first()->getRouteKey()])
        ->fillForm(['rupees_per_hour' => 200])
        ->call('save');

    expect(Activity::latest('created_at')->first())
        ->action->toBe('rate.changed')
        ->user_id->toBe($owner->id)
        ->data->toMatchArray(['fields' => ['paise_per_hour']]);
});

it('moves a table on the map, with a preview', function () {
    owner();
    $pool = station('Pool 2');

    Livewire::test(EditStation::class, ['record' => $pool->getRouteKey()])
        ->assertSee('data-map-preview', false)
        ->fillForm(['map_x' => 40, 'label_side' => 'left'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($pool->fresh())->map_x->toBe(40)->label_side->toBe('left');
});

it('lists upcoming bookings when switching a table off, and keeps them', function () {
    owner();
    $booking = bookingAt(station('Pool 2'), '2026-12-11 18:00');

    Livewire::test(EditStation::class, ['record' => station('Pool 2')->getRouteKey()])
        ->assertSee($booking->code)
        ->fillForm(['active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(station('Pool 2')->active)->toBeFalse()
        ->and($booking->fresh()->status)->toBe('booked');
});

it('flags a booking on a switched-off table at the counter', function () {
    $club = readyClub();
    $booking = bookingAt(station('Pool 2'), '2026-12-10 18:00');
    station('Pool 2')->update(['active' => false]);

    expect(CounterBoard::bookingRow($booking->fresh())['station_off'])->toBeTrue();
    Livewire::actingAs(User::factory()->staff($club)->create())->test(Counter::class)
        ->call('openBookings')
        ->assertSee('Table off');
});

it('offers delete only for a table nothing points at', function () {
    owner();
    bookingAt(station('Pool 2'), '2026-12-11 18:00');
    $spare = Station::create(['club_id' => station('Pool 1')->club_id, 'game' => 'pool', 'number' => 3, 'name' => 'Pool 3', 'map_x' => 10, 'map_y' => 10, 'map_w' => 80, 'map_h' => 140]);

    Livewire::test(ListStations::class)
        ->assertActionHidden(TestAction::make('delete')->table(station('Pool 2')))
        ->assertActionVisible(TestAction::make('delete')->table($spare));
});

it('adds a table only for a game that has a price', function () {
    owner();
    Rate::where('game', 'pool')->delete();

    Livewire::test(CreateStation::class)
        ->fillForm(['name' => 'Pool 3', 'game' => 'pool', 'number' => 3])
        ->call('create')
        ->assertHasFormErrors(['game']);
});

it('refuses a second table with the same game and number', function () {
    owner();

    Livewire::test(CreateStation::class)
        ->fillForm(['name' => 'Snooker again', 'game' => 'snooker', 'number' => 1])
        ->call('create')
        ->assertHasFormErrors(['number']);
});
