<?php

namespace App\Console\Commands;

use App\Hub\HubException;
use App\Hub\UnpairHub;
use App\Models\Club;
use Illuminate\Console\Command;

class HubUnpairCommand extends Command
{
    protected $signature = 'sixpocket:hub-unpair {club : The club slug} {--force : Remove a PC that may still have changes to send}';

    protected $description = 'Cut the club PC off so the website counter takes over again';

    public function handle(UnpairHub $unpair): int
    {
        $club = Club::where('slug', $this->argument('club'))->first();
        if (! $club) {
            $this->error('No club with that slug.');

            return self::FAILURE;
        }

        try {
            $unpair->handle($club, now(), (bool) $this->option('force'));
        } catch (HubException $e) {
            $this->error($e->getMessage());
            $this->line('Run again with --force to remove it anyway.');

            return self::FAILURE;
        }

        $this->info("{$club->name} has no club PC now. The counter runs on the website.");

        return self::SUCCESS;
    }
}
