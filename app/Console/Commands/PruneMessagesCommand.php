<?php

namespace App\Console\Commands;

use App\Models\MemberLogin;
use App\Models\Message;
use Illuminate\Console\Command;

/** What the privacy notice promises about sign-ins and messages. */
class PruneMessagesCommand extends Command
{
    protected $signature = 'messages:prune';

    protected $description = 'Clear ended sign-ins and message records';

    public function handle(): int
    {
        MemberLogin::where('expires_at', '<=', now())->delete();
        Message::where('created_at', '<', now()->subDays(90))->delete();

        return self::SUCCESS;
    }
}
