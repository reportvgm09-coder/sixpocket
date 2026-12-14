<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Club;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Demo logins for trying the site locally. Never run on the live site.
 *
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder creates logins with known passwords. It must not run in production.');
        }

        $club = Club::firstOrCreate(['slug' => config('sixpocket.club')], ['name' => 'The Six Pocket']);

        $owner = User::updateOrCreate(['email' => 'owner@sixpocket.test'], [
            'name' => 'Demo Owner', 'phone' => '+919876543210', 'password' => 'sixpocket-demo', 'active' => true,
        ]);
        $staff = User::updateOrCreate(['phone' => '+919123456789'], [
            'name' => 'Demo Staff', 'email' => null, 'password' => 'sixpocket-demo', 'active' => true,
        ]);

        $owner->clubs()->syncWithoutDetaching([$club->id => ['role' => Role::Owner->value]]);
        $staff->clubs()->syncWithoutDetaching([$club->id => ['role' => Role::Staff->value]]);
    }
}
