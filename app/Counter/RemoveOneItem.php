<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\BillLine;
use App\Models\KitchenSlip;
use App\Models\User;
use App\Printing\Kitchen;
use App\Printing\PrintSlip;
use App\Support\Mode;
use Illuminate\Support\Facades\DB;

/**
 * Takes one of a café item off an open bill.
 */
final class RemoveOneItem
{
    public function __construct(private Kitchen $kitchen, private PrintSlip $print) {}

    public function handle(BillLine $line, User $by): void
    {
        $cancel = DB::transaction(function () use ($line, $by) {
            $bill = Locks::editableBill($line->bill);
            $line = BillLine::whereKey($line->id)->lockForUpdate()->first()
                ?? throw new CounterException('That item has already been removed.');

            if ($line->type !== BillLine::CAFE) {
                throw new CounterException('Only café items can be removed.');
            }

            $left = $line->qty - 1;
            // Only what the kitchen was told to make needs cancelling.
            $sent = min($line->sent_qty, $left);
            $unmake = $line->sent_qty - $sent;
            if ($left > 0) {
                $line->update(['qty' => $left, 'total_paise' => $left * $line->unit_paise, 'sent_qty' => $sent]);
            } else {
                $line->delete();
            }

            Activity::record('bill.item_removed', $bill, $by, ['item' => $line->description]);

            return $unmake && Mode::isHub()
                ? $this->kitchen->slip($bill, KitchenSlip::CANCEL, [['qty' => $unmake, 'name' => $line->description]], null, $by)
                : null;
        });

        if ($cancel) {
            $this->print->handle($cancel);
        }
    }
}
