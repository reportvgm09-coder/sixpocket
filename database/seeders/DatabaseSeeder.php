<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Safe to run on the live site: the club, its stations, prices and tax
     * categories. No logins; create the owner's with
     * php artisan sixpocket:create-owner
     */
    public function run(): void
    {
        $this->call(ClubSetupSeeder::class);
    }
}
