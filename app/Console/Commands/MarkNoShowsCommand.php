<?php

namespace App\Console\Commands;

use App\Booking\MarkNoShows;
use App\Models\Club;
use Illuminate\Console\Command;

class MarkNoShowsCommand extends Command
{
    protected $signature = 'bookings:mark-no-shows';

    protected $description = 'Mark bookings nobody checked in for as no-shows';

    public function handle(): int
    {
        $marked = Club::all()->sum(fn (Club $club) => MarkNoShows::run($club, now()));
        $this->info("Marked {$marked} no-shows.");

        return self::SUCCESS;
    }
}
