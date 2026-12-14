<?php

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\Club;
use App\Models\Rate;
use App\Models\Station;
use App\Models\TaxCategory;
use Database\Seeders\ClubSetupSeeder;

beforeEach(function () {
    config(['sixpocket.club' => 'six-pocket']);
});

it('sets up the six stations with their map places', function () {
    $this->seed(ClubSetupSeeder::class);

    $club = Club::current();
    expect($club->stations()->orderBy('sort')->pluck('name')->all())
        ->toBe(['Snooker 1', 'Snooker 2', 'Pool 1', 'Pool 2', 'PS5 1', 'PS5 2']);

    $snooker1 = $club->stations()->where('name', 'Snooker 1')->first();
    expect([$snooker1->map_x, $snooker1->map_y, $snooker1->map_w, $snooker1->map_h])->toBe([85, 158, 220, 120])
        ->and($snooker1->game)->toBe(Game::Snooker);
});

it('prices each game per hour', function () {
    $this->seed(ClubSetupSeeder::class);
    $station = fn (string $name) => Station::where('name', $name)->firstOrFail();

    expect($station('Snooker 1')->rateFor(null)->paise_per_hour)->toBe(36000)
        ->and($station('Pool 2')->rateFor(null)->paise_per_hour)->toBe(18000)
        ->and($station('PS5 1')->rateFor(PlayerMode::Single)->paise_per_hour)->toBe(20000)
        ->and($station('PS5 1')->rateFor(PlayerMode::Double)->paise_per_hour)->toBe(25000);
});

it('leaves GST rates and the GSTIN for the accountant', function () {
    $this->seed(ClubSetupSeeder::class);

    expect(TaxCategory::pluck('name')->sort()->values()->all())->toBe(['Café food and drinks', 'Table and gaming time'])
        ->and(TaxCategory::whereNotNull('rate_bp')->count())->toBe(0)
        ->and(Club::current()->missingGstDetails())->toContain('GSTIN');
});

it('can run twice without duplicating anything', function () {
    $this->seed(ClubSetupSeeder::class);
    $this->seed(ClubSetupSeeder::class);

    expect(Club::count())->toBe(1)
        ->and(Station::count())->toBe(6)
        ->and(TaxCategory::count())->toBe(2)
        ->and(Rate::count())->toBe(4);
});
