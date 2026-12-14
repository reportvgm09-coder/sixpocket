<?php

namespace Database\Seeders;

use App\Models\Club;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Safe to run on the live site: creates the club, no logins.
     * Create the owner's login with: php artisan sixpocket:create-owner
     */
    public function run(): void
    {
        Club::firstOrCreate(['slug' => config('sixpocket.club')], ['name' => 'The Six Pocket']);
    }
}
