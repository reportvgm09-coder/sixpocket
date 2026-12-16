<?php

namespace App\Console\Commands;

use App\Hub\HubException;
use App\Hub\IssuePairingCode;
use App\Models\Club;
use Illuminate\Console\Command;

class HubPairCommand extends Command
{
    protected $signature = 'sixpocket:hub-pair {club : The club slug} {--force : Replace a PC that may still have changes to send}';

    protected $description = 'Give a one-time code that pairs the club PC with the website';

    public function handle(IssuePairingCode $issue): int
    {
        $club = Club::where('slug', $this->argument('club'))->first();
        if (! $club) {
            $this->error('No club with that slug.');

            return self::FAILURE;
        }

        try {
            $code = $issue->handle($club, now(), (bool) $this->option('force'));
        } catch (HubException $e) {
            $this->error($e->getMessage());
            $this->line('Run again with --force to pair anyway.');

            return self::FAILURE;
        }

        $minutes = config('sixpocket.hub.pairing_code_minutes');
        $this->info("Pairing code: {$code}");
        $this->line("Type it into the counter app on the club PC within {$minutes} minutes.");

        return self::SUCCESS;
    }
}
