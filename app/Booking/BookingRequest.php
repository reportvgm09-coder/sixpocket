<?php

namespace App\Booking;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What someone asked to book. The date is the business day the start
 * belongs to, so a 12:30 AM start on a Friday night carries Friday's date.
 */
final readonly class BookingRequest
{
    public function __construct(
        public Game $game,
        public ?int $stationId,
        public ?PlayerMode $mode,
        public CarbonImmutable $date,
        public CarbonImmutable $startsAt,
        public int $minutes,
        public string $name,
        public string $phone,
        public string $source = 'online',
        public ?User $by = null,
        public ?string $ip = null,
        public ?string $requestToken = null,
    ) {}
}
