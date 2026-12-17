<?php

namespace Database\Seeders;

use App\Enums\Game;
use App\Models\Club;
use App\Models\ExpenseCategory;
use App\Models\OpeningHour;
use App\Models\Rate;
use App\Models\Station;
use App\Models\TaxCategory;
use Illuminate\Database\Seeder;

/**
 * The club's stations, prices and tax categories, as agreed in the design.
 * Safe on the live site and safe to run again: it only adds what's missing,
 * so it never undoes the owner's changes. GST rates, SAC codes and the
 * club's GST details are left empty for the client's accountant.
 */
class ClubSetupSeeder extends Seeder
{
    private const STATIONS = [
        // game, number, x, y, w, h, label side
        [Game::Snooker, 1, 85, 158, 220, 120, 'left'],
        [Game::Snooker, 2, 85, 12, 220, 120, 'top'],
        [Game::Pool, 1, 93, 330, 80, 142, 'bottom'],
        [Game::Pool, 2, 232, 328, 80, 142, 'bottom'],
        [Game::Ps5, 1, 6, 400, 66, 58, 'side'],
        [Game::Ps5, 2, 6, 468, 66, 58, 'side'],
    ];

    private const RATES = [
        // game, mode, paise per hour (prices include GST)
        [Game::Snooker, null, 36000],
        [Game::Pool, null, 18000],
        [Game::Ps5, 'single', 20000],
        [Game::Ps5, 'double', 25000],
    ];

    /** The owner can rename, add and hide these in the panel. */
    private const EXPENSE_CATEGORIES = ['Rent', 'Electricity', 'Salaries', 'Café supplies', 'Repairs', 'Cleaning', 'Other'];

    public function run(): void
    {
        $club = Club::firstOrCreate(['slug' => config('sixpocket.club')], ['name' => 'The Six Pocket']);

        $tableTime = TaxCategory::firstOrCreate(['club_id' => $club->id, 'name' => 'Table and gaming time']);
        TaxCategory::firstOrCreate(['club_id' => $club->id, 'name' => 'Café food and drinks']);

        foreach (self::STATIONS as $sort => [$game, $number, $x, $y, $w, $h, $label]) {
            Station::firstOrCreate(
                ['club_id' => $club->id, 'game' => $game, 'number' => $number],
                [
                    'name' => "{$game->label()} {$number}",
                    'map_x' => $x, 'map_y' => $y, 'map_w' => $w, 'map_h' => $h,
                    'label_side' => $label, 'sort' => $sort + 1,
                ],
            );
        }

        // Placeholder hours until the client confirms them: 11 AM to 1 AM.
        foreach (range(0, 6) as $weekday) {
            OpeningHour::firstOrCreate(
                ['club_id' => $club->id, 'weekday' => $weekday],
                ['opens_at' => '11:00', 'closes_at' => '01:00', 'closed' => false],
            );
        }

        foreach (self::EXPENSE_CATEGORIES as $sort => $name) {
            ExpenseCategory::firstOrCreate(['club_id' => $club->id, 'name' => $name], ['sort' => $sort + 1]);
        }

        foreach (self::RATES as [$game, $mode, $paise]) {
            Rate::firstOrCreate(
                ['club_id' => $club->id, 'game' => $game, 'mode' => $mode],
                ['paise_per_hour' => $paise, 'tax_category_id' => $tableTime->id],
            );
        }
    }
}
