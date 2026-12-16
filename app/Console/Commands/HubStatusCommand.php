<?php

namespace App\Console\Commands;

use App\Models\Club;
use Illuminate\Console\Command;

class HubStatusCommand extends Command
{
    protected $signature = 'sixpocket:hub-status {club : The club slug}';

    protected $description = 'Show when the club PC was last in contact, its version and what it has waiting';

    public function handle(): int
    {
        $club = Club::where('slug', $this->argument('club'))->first();
        if (! $club) {
            $this->error('No club with that slug.');

            return self::FAILURE;
        }

        $hub = $club->hub()->first();
        if (! $hub) {
            $this->line("No PC is paired with {$club->name}. The counter runs on the website.");

            return self::SUCCESS;
        }

        $when = fn ($time) => $time ? $time->format('j M, g:i:s A').' ('.$time->diffForHumans().')' : 'never';

        $this->table(['', ''], [
            ['PC', $hub->name],
            ['App version', $hub->app_version],
            ['Last contact', $when($hub->last_seen_at)],
            ['Caught up', $when($hub->caught_up_at)],
            ['Changes waiting', (string) $hub->pending],
            ['Paired', $hub->created_at->format('j M Y, g:i A')],
        ]);

        return self::SUCCESS;
    }
}
