<?php

namespace App\Console\Commands;

use App\Booking\MarkNoShows;
use App\Hub\HubState;
use App\Models\Club;
use App\Support\Mode;
use Illuminate\Console\Command;

class MarkNoShowsCommand extends Command
{
    protected $signature = 'bookings:mark-no-shows';

    protected $description = 'Mark bookings nobody checked in for as no-shows';

    public function handle(): int
    {
        // The club PC marks its own club's no-shows; the website leaves a club
        // with a PC to it, since check-ins happen there.
        $clubs = Mode::isHub()
            ? Club::whereKey(HubState::clubId())->get()
            : Club::all()->reject(fn (Club $club) => $club->hasHub());

        $marked = $clubs->sum(fn (Club $club) => MarkNoShows::run($club, now()));
        $this->info("Marked {$marked} no-shows.");

        return self::SUCCESS;
    }
}
