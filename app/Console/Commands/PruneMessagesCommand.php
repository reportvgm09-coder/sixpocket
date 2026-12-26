<?php

namespace App\Console\Commands;

use App\Models\LoginCode;
use App\Models\MemberLogin;
use App\Models\Message;
use Illuminate\Console\Command;

/** What the privacy notice promises about codes, sign-ins and messages. */
class PruneMessagesCommand extends Command
{
    protected $signature = 'messages:prune';

    protected $description = 'Clear old login codes, ended sign-ins and message records';

    public function handle(): int
    {
        LoginCode::where('sent_at', '<', now()->subDay())->delete();
        MemberLogin::where('expires_at', '<=', now())->delete();
        Message::where('created_at', '<', now()->subDays(90))->delete();

        return self::SUCCESS;
    }
}
