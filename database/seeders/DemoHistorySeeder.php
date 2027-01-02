<?php

namespace Database\Seeders;

use App\Billing\BillSummary;
use App\Counter\AddMenuItem;
use App\Counter\PayBill;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Enums\PlayerMode;
use App\Models\Bill;
use App\Models\Club;
use App\Models\MenuItem;
use App\Models\Station;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Three months of made-up bills, so the owner's charts have something to
 * show on a local copy. Run DemoSeeder first. Never on the live site.
 *
 *   php artisan db:seed --class=DemoHistorySeeder
 */
class DemoHistorySeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoHistorySeeder makes up bills. It must not run in production.');
        }
        if (Bill::exists()) {
            throw new RuntimeException('This copy already has bills. Made-up ones would mix with them.');
        }

        $club = Club::current();
        $now = CarbonImmutable::now();
        $staff = User::where('active', true)->orderBy('id')->get();
        $menu = MenuItem::where('club_id', $club->id)->get();
        mt_srand(6);

        $visits = [];
        foreach (Station::where('club_id', $club->id)->get() as $station) {
            for ($day = $now->subDays(89)->startOfDay(); $day <= $now; $day = $day->addDay()) {
                $at = $day->setTime(11, mt_rand(0, 59));
                while ($at < $day->setTime(22, 30)) {
                    $minutes = mt_rand(6, 24) * 5;
                    $busy = ($at->hour >= 17 ? 65 : 20) + ($day->isWeekend() ? 20 : 0);
                    if (mt_rand(1, 100) <= $busy && $at->addMinutes($minutes) < $now) {
                        $visits[] = [$at, $at->addMinutes($minutes), $station];
                    }
                    $at = $at->addMinutes($minutes + mt_rand(10, 60));
                }
            }
        }
        // In the order they were paid, so invoice numbers run with time.
        usort($visits, fn ($a, $b) => $a[1] <=> $b[1]);

        try {
            DB::transaction(function () use ($visits, $staff, $menu) {
                foreach ($visits as [$start, $end, $station]) {
                    $by = $staff[mt_rand(1, 100) <= 70 ? $staff->count() - 1 : 0];
                    Carbon::setTestNow($start);
                    $mode = $station->game->value === 'ps5' ? (mt_rand(0, 1) ? PlayerMode::Double : PlayerMode::Single) : null;
                    $session = app(StartSession::class)->handle($station, $by, mode: $mode);
                    Carbon::setTestNow($end);
                    $bill = app(StopSession::class)->handle($session, $by);
                    for ($i = mt_rand(0, 3); $i > 0; $i--) {
                        app(AddMenuItem::class)->handle($bill, $menu->random(), $by);
                    }
                    $method = ['upi', 'upi', 'upi', 'cash', 'cash', 'card'][mt_rand(0, 5)];
                    app(PayBill::class)->handle($bill, [$method => BillSummary::for($bill->fresh())['total_paise']], $by);
                }
            });
        } finally {
            Carbon::setTestNow();
        }
    }
}
