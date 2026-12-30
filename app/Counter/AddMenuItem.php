<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds a café item to an open bill at today's menu price. A line already on
 * the bill keeps the price it was added at.
 */
final class AddMenuItem
{
    public function handle(Bill $bill, MenuItem $item, User $by, int $qty = 1): BillLine
    {
        if ($qty < 1) {
            throw new CounterException('Add at least one.');
        }

        return DB::transaction(function () use ($bill, $item, $by, $qty) {
            $bill = Locks::editableBill($bill);
            $item = MenuItem::findOrFail($item->id);

            if ($item->club_id !== $bill->club_id) {
                throw new CounterException("{$item->name} isn't on this club's menu.");
            }
            if (! $item->available) {
                throw new CounterException("{$item->name} is not available right now.");
            }

            $line = $bill->lines()
                ->where('menu_item_id', $item->id)
                ->where('unit_paise', $item->price_paise)
                ->first();

            if ($line) {
                $line->update(['qty' => $line->qty + $qty, 'total_paise' => ($line->qty + $qty) * $line->unit_paise]);
            } else {
                $line = $bill->lines()->create([
                    'type' => BillLine::CAFE,
                    'description' => $item->name,
                    'menu_item_id' => $item->id,
                    'qty' => $qty,
                    'unit_paise' => $item->price_paise,
                    'total_paise' => $qty * $item->price_paise,
                    'tax_category_id' => $item->taxCategory()->id,
                ]);
            }

            Activity::record('bill.item_added', $bill, $by, ['item' => $item->name, 'qty' => $qty]);

            return $line;
        });
    }
}
