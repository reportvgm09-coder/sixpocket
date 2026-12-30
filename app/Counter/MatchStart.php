<?php

namespace App\Counter;

use App\Enums\PlayerMode;
use Carbon\CarbonInterface;

/**
 * What staff chose on the way to starting a table.
 */
final readonly class MatchStart
{
    /**
     * @param  list<?int>  $players  customers in a members match; null is a guest
     * @param  bool  $lateArrival  staff say a no-show has come after all
     * @param  ?int  $minutes  how long a walk-in plays; null is open
     * @param  ?CarbonInterface  $until  instead of minutes: the next booking's start
     * @param  ?CarbonInterface  $at  when the button was pressed, if not now
     */
    public function __construct(
        public string $match,
        public ?string $bookingId = null,
        public ?string $code = null,
        public bool $codeSkipped = false,
        public bool $lateArrival = false,
        public array $players = [],
        public ?PlayerMode $mode = null,
        public ?int $minutes = null,
        public ?CarbonInterface $until = null,
        public bool $allowClash = false,
        public ?CarbonInterface $at = null,
    ) {}
}
