<?php

namespace App\Hub;

final readonly class SyncResult
{
    public function __construct(
        public int $pushed = 0,
        public int $pulled = 0,
        public int $newOnlineBookings = 0,
        public bool $online = false,
    ) {}
}
