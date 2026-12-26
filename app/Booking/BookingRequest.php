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
        public ?string $id = null,          // chosen by the club PC, so a resend is the same booking
        public ?string $code = null,        // chosen by the club PC; a taken code is replaced
        public ?string $accessToken = null, // chosen by the club PC, for the booking's link
        public bool $madeOffline = false,   // saved on the club PC while the website couldn't be reached
        public bool $whatsapp = true,       // may be messaged about this booking
    ) {}
}
