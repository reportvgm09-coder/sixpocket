<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Bill;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Puts a split bill back together, while nobody has paid their share. */
final class UndoSplit
{
    public function handle(Bill $bill, User $by): Bill
    {
        return DB::transaction(function () use ($bill, $by) {
            $bill = Bill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($bill->status !== Bill::SPLIT) {
                throw new CounterException('This bill isn’t split.');
            }
            $shares = $bill->shares()->lockForUpdate()->get();
            if ($shares->contains(fn (Bill $share) => ! $share->isOpen())) {
                throw new CounterException('Someone has already paid. The owner can cancel a paid bill.');
            }

            // One by one, so each is taken off the website too.
            $shares->each(function (Bill $share) {
                $share->lines()->get()->each->delete();
                $share->delete();
            });
            $bill->update(['status' => Bill::OPEN]);
            Activity::record('bill.split_undone', $bill, $by);

            return $bill;
        });
    }
}
