<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Bill;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Throws away a bill opened by mistake. Only an open bill with nothing on
 * it and no table time can go; it never had an invoice number.
 */
final class DiscardBill
{
    public function handle(Bill $bill, User $by): void
    {
        DB::transaction(function () use ($bill, $by) {
            $bill = Locks::openBill($bill);

            if ($bill->lines()->exists() || $bill->sessions()->exists()) {
                throw new CounterException('Only an empty bill can be discarded.');
            }

            Activity::record('bill.discarded', $bill, $by);
            $bill->delete();
        });
    }
}
