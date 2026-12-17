<?php

namespace App\Counter;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\Club;
use App\Models\User;

/**
 * The owner cancels a paid bill (admin design, 8.3). It keeps its invoice
 * number, drops out of takings and shows as cancelled in the GST report and
 * on the customer's invoice. Cash taken isn't changed: a refund is recorded
 * as a paid-out.
 */
final class CancelPaidBill
{
    public function handle(Bill $bill, string $reason, User $by): Bill
    {
        if ($by->roleIn(Club::findOrFail($bill->club_id)) !== Role::Owner) {
            throw new CounterException('Only the owner can cancel a paid bill.');
        }

        if ($bill->status !== Bill::PAID) {
            throw new CounterException('Only a paid bill can be cancelled.');
        }

        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 120) {
            throw new CounterException('Say why the bill is cancelled.');
        }

        $bill->update([
            'status' => Bill::CANCELLED,
            'cancelled_at' => now(),
            'cancelled_by' => $by->id,
            'cancel_reason' => $reason,
        ]);

        Activity::record('bill.cancelled', $bill, $by, ['reason' => $reason]);

        return $bill;
    }
}
