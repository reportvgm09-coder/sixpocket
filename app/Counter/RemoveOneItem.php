<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\BillLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes one of a café item off an open bill.
 */
final class RemoveOneItem
{
    public function handle(BillLine $line, User $by): void
    {
        DB::transaction(function () use ($line, $by) {
            $bill = Locks::openBill($line->bill);
            $line = BillLine::whereKey($line->id)->lockForUpdate()->first()
                ?? throw new CounterException('That item has already been removed.');

            if ($line->type !== BillLine::CAFE) {
                throw new CounterException('Only café items can be removed.');
            }

            if ($line->qty > 1) {
                $line->update(['qty' => $line->qty - 1, 'total_paise' => ($line->qty - 1) * $line->unit_paise]);
            } else {
                $line->delete();
            }

            Activity::record('bill.item_removed', $bill, $by, ['item' => $line->description]);
        });
    }
}
