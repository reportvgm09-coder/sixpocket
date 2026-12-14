<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Bill;
use App\Models\Club;
use App\Models\User;

/**
 * A bill for café items only, for someone who isn't playing.
 */
final class OpenCafeBill
{
    public function handle(Club $club, User $by, ?string $customerName = null): Bill
    {
        $bill = Bill::create([
            'club_id' => $club->id,
            'customer_name' => filled($customerName) ? trim($customerName) : null,
            'status' => Bill::OPEN,
            'opened_by' => $by->id,
        ]);

        Activity::record('bill.opened', $bill, $by);

        return $bill;
    }
}
