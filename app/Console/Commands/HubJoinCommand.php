<?php

namespace App\Console\Commands;

use App\Hub\HubRefused;
use App\Hub\HubState;
use App\Hub\HubUnreachable;
use App\Hub\PairWithWebsite;
use App\Support\Mode;
use Illuminate\Console\Command;

/** The setup screen's pairing, for the demo on a developer's PC, which has nobody to type a code. */
class HubJoinCommand extends Command
{
    protected $signature = 'sixpocket:hub-join {website} {code}';

    protected $description = 'Pair this PC with a website running on the same machine';

    public function handle(PairWithWebsite $pair): int
    {
        if (! Mode::isHub()) {
            $this->error('This runs on the club PC only.');

            return self::FAILURE;
        }
        // The code and the PC's token would travel unencrypted to anywhere else.
        if (! in_array(parse_url($this->argument('website'), PHP_URL_HOST), ['127.0.0.1', 'localhost'], true)) {
            $this->error('Only for a website on this machine. Use the setup screen instead.');

            return self::FAILURE;
        }
        $state = HubState::load();
        if ($state->isPaired() && ! $state->replaced) {
            $this->info('Already paired.');

            return self::SUCCESS;
        }

        try {
            $pair->handle($this->argument('website'), $this->argument('code'), gethostname() ?: 'Demo PC');
        } catch (HubRefused|HubUnreachable $e) {
            $this->error($e->getMessage() ?: 'The website did not answer.');

            return self::FAILURE;
        }
        $this->info('Paired.');

        return self::SUCCESS;
    }
}
