<?php

namespace App\Counter;

use App\Billing\Discount;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sets or clears a bill's discount. A discount always needs a reason.
 */
final class ApplyDiscount
{
    public function handle(Bill $bill, ?Discount $discount, ?string $reason, User $by): void
    {
        $reason = trim((string) $reason);
        if ($discount && mb_strlen($reason) < 3) {
            throw new CounterException('Give a reason for the discount.');
        }

        DB::transaction(function () use ($bill, $discount, $reason, $by) {
            $bill = Locks::editableBill($bill);
            $bill->update([
                'discount_type' => $discount?->type,
                'discount_value' => $discount?->value,
                'discount_reason' => $discount ? $reason : null,
            ]);

            Activity::record('bill.discount_set', $bill, $by, $discount
                ? ['type' => $discount->type, 'value' => $discount->value, 'reason' => $reason]
                : ['cleared' => true]);
        });
    }
}
