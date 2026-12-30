<?php

namespace App\Console\Commands;

use App\Models\CounterRequest;
use Illuminate\Console\Command;

class PruneRequestsCommand extends Command
{
    protected $signature = 'sixpocket:prune-requests';

    protected $description = 'Clear what the website asked the club PC to do, a day after it was settled';

    public function handle(): int
    {
        CounterRequest::where('created_at', '<', now()->subDay())
            ->where(fn ($q) => $q->whereNotIn('status', [CounterRequest::WAITING, CounterRequest::TAKEN])
                // a PC that never came back
                ->orWhere('created_at', '<', now()->subDays(7)))
            ->delete();

        return self::SUCCESS;
    }
}
