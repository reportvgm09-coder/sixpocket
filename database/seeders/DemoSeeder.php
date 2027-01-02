<?php

namespace Database\Seeders;

use App\Credit\Customers;
use App\Enums\Role;
use App\Members\MakeMember;
use App\Models\Club;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\TaxCategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Demo logins, placeholder GST details and a sample menu, for trying the
 * site locally. Never run on the live site: the GST rates and codes here
 * are placeholders (marked DEMO), not the club's real ones.
 *
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    private const MENU = [
        'Drinks' => [['Masala chai', 30, true], ['Cold coffee', 90, true], ['Lime soda', 50, true]],
        'Food' => [['Cheese Maggi', 80, true], ['Fries', 100, true], ['Club sandwich', 120, false]],
        // Handed over at the counter: no kitchen slip.
        'Bottles' => [['Water', 20, true]],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder creates logins with known passwords. It must not run in production.');
        }

        $this->call(ClubSetupSeeder::class);
        $club = Club::current();

        $club->update([
            'legal_name' => 'Six Pocket Demo Pvt Ltd',
            'gstin' => '27AAAAA0000A1Z5',
            'address' => 'Demo address, Mumbai 400001',
            'state' => 'Maharashtra',
            'state_code' => '27',
            // Demo contact details, so Call, WhatsApp and Directions show.
            'phone' => '+919876543210',
            'whatsapp' => '919876543210',
            'maps_url' => 'https://maps.google.com/?q=The+Six+Pocket',
        ]);
        TaxCategory::where('club_id', $club->id)->where('name', 'Table and gaming time')->update(['rate_bp' => 1800, 'hsn_sac' => 'DEMO']);
        $cafe = TaxCategory::where('club_id', $club->id)->where('name', 'Café food and drinks')->first();
        $cafe->update(['rate_bp' => 500, 'hsn_sac' => 'DEMO']);

        foreach (array_keys(self::MENU) as $sort => $name) {
            $category = MenuCategory::firstOrCreate(
                ['club_id' => $club->id, 'name' => $name],
                ['sort' => $sort, 'tax_category_id' => $cafe->id, 'kitchen' => $name !== 'Bottles'],
            );
            foreach (self::MENU[$name] as $i => [$item, $rupees, $veg]) {
                MenuItem::firstOrCreate(
                    ['club_id' => $club->id, 'name' => $item],
                    ['menu_category_id' => $category->id, 'price_paise' => $rupees * 100, 'veg' => $veg, 'sort' => $i],
                );
            }
        }

        $owner = User::updateOrCreate(['email' => 'owner@sixpocket.test'], [
            'name' => 'Demo Owner', 'phone' => '+919876543210', 'password' => 'sixpocket-demo', 'active' => true,
        ]);
        $staff = User::updateOrCreate(['phone' => '+919123456789'], [
            'name' => 'Demo Staff', 'email' => null, 'password' => 'sixpocket-demo', 'active' => true,
        ]);

        $owner->clubs()->syncWithoutDetaching([$club->id => ['role' => Role::Owner->value]]);
        $staff->clubs()->syncWithoutDetaching([$club->id => ['role' => Role::Staff->value]]);

        // One regular who is a member. Demo login on the website: 98000 00001, code 246810.
        $regular = app(Customers::class)->forPhone('9800000001', 'Ravi (demo)');
        app(MakeMember::class)->handle($club, $regular, $staff)->update(['code_hash' => Hash::make('246810')]);
    }
}
