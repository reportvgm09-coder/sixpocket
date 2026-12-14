<?php

namespace App\Billing;

use Carbon\CarbonInterface;

/**
 * A stretch of a session charged at one hourly rate.
 */
final readonly class Segment
{
    public function __construct(
        public int $ratePaisePerHour,
        public CarbonInterface $start,
        public CarbonInterface $end,
        public string $label,
    ) {}
}
