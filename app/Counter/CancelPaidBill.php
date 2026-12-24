<?php

namespace App\Counter;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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

        DB::transaction(function () use ($bill, $reason, $by) {
            $bill->update([
                'status' => Bill::CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancel_reason' => $reason,
            ]);

            // What went on the customer's account comes off again.
            foreach (CreditEntry::where('bill_id', $bill->id)->where('type', CreditEntry::CHARGE)->get() as $charge) {
                CreditEntry::create([
                    'club_id' => $charge->club_id, 'customer_id' => $charge->customer_id, 'type' => CreditEntry::CANCEL,
                    'amount_paise' => -$charge->amount_paise, 'bill_id' => $bill->id, 'user_id' => $by->id, 'source' => CreditEntry::COUNTER,
                ]);
            }

            Activity::record('bill.cancelled', $bill, $by, ['reason' => $reason]);
        });

        return $bill;
    }
}
