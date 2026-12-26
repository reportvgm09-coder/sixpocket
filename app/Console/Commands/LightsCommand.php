<?php

namespace App\Console\Commands;

use App\Lights\KeepLights;
use App\Support\Mode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The club PC's lights process. With --loop it runs for as long as the app
 * does, apart from the sync so neither waits for the other.
 */
class LightsCommand extends Command
{
    protected $signature = 'sixpocket:lights {--loop : Keep running}';

    protected $description = 'Switch the table lights and TVs to match the floor';

    public function handle(): int
    {
        if (! Mode::isHub()) {
            $this->error('This runs on the club PC only.');

            return self::FAILURE;
        }

        do {
            try {
                app(KeepLights::class)->tick(now());
            } catch (Throwable $e) {
                Log::error('Lights tick failed', ['exception' => $e]);
            }
            if ($this->option('loop')) {
                sleep(1);
            }
        } while ($this->option('loop'));

        return self::SUCCESS;
    }
}
