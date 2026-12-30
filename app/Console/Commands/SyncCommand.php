<?php

namespace App\Console\Commands;

use App\Hub\HubState;
use App\Hub\SyncCycle;
use App\Hub\SyncResult;
use App\Models\OutboxEntry;
use App\Support\Mode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The club PC's sync process. With --loop it runs for as long as the app
 * does: a cycle at once when something is waiting, otherwise every 5 seconds,
 * or every second while the website's Tables page is open.
 */
class SyncCommand extends Command
{
    protected $signature = 'sixpocket:sync {--loop : Keep running}';

    protected $description = 'Send the club PC’s changes to the website and fetch the website’s';

    public function handle(): int
    {
        if (! Mode::isHub()) {
            $this->error('This runs on the club PC only.');

            return self::FAILURE;
        }

        if (! $this->option('loop')) {
            $result = $this->cycle();
            $this->line($result === null ? 'Sync failed; see the log.' : ($result->online
                ? "Sent {$result->pushed}, fetched {$result->pulled}."
                : 'The website can’t be reached. Nothing is lost; it will be sent later.'));

            return self::SUCCESS;
        }

        $last = 0;
        while (true) { // @phpstan-ignore while.alwaysTrue
            if (OutboxEntry::exists() || time() - $last >= self::secondsBetween(HubState::load()->fast)) {
                $this->cycle();
                $last = time();
            }
            sleep(1);
        }
    }

    /** Every second while staff have the website's Tables page open. */
    public static function secondsBetween(bool $fast): int
    {
        return (int) config($fast ? 'sixpocket.hub.fast_seconds' : 'sixpocket.hub.sync_seconds');
    }

    private function cycle(): ?SyncResult
    {
        try {
            return app(SyncCycle::class)->run(now());
        } catch (Throwable $e) {
            Log::error('Sync cycle failed', ['exception' => $e]);

            return null;
        }
    }
}
