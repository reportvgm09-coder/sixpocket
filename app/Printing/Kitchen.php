<?php

namespace App\Printing;

use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Club;
use App\Models\KitchenSlip;
use App\Models\MenuItem;
use App\Models\User;
use App\Reports\DayRange;

/**
 * What a bill still owes the kitchen, and the slips that have gone to it.
 */
final class Kitchen
{
    /**
     * Café lines with items the kitchen has not been sent.
     *
     * @return list<array{line: BillLine, qty: int}>
     */
    public function unsent(Bill $bill): array
    {
        $lines = $bill->lines()->where('type', BillLine::CAFE)->get()
            ->filter(fn (BillLine $line) => $line->qty > $line->sent_qty);
        $cooked = MenuItem::with('category')->findMany($lines->pluck('menu_item_id'))
            ->filter(fn (MenuItem $item) => $item->category->kitchen)
            ->keyBy('id');

        return $lines->filter(fn (BillLine $line) => $cooked->has($line->menu_item_id))
            ->map(fn (BillLine $line) => ['line' => $line, 'qty' => $line->qty - $line->sent_qty])
            ->values()->all();
    }

    /**
     * Records the next slip of the business day. Call inside a transaction.
     *
     * @param  list<array{qty: int, name: string}>  $items
     */
    public function slip(Bill $bill, string $kind, array $items, ?string $note, User $by): KitchenSlip
    {
        $club = Club::whereKey($bill->club_id)->lockForUpdate()->firstOrFail();
        $day = DayRange::of($club, now(), now())->dayOf(now());

        return KitchenSlip::create([
            'club_id' => $club->id,
            'bill_id' => $bill->id,
            'business_day' => $day,
            'number' => 1 + (int) KitchenSlip::where('club_id', $club->id)->whereDate('business_day', $day)->max('number'),
            'kind' => $kind,
            'items' => $items,
            'place' => $this->place($bill),
            'note' => $note,
            'user_id' => $by->id,
        ]);
    }

    /**
     * Where the order goes: the tables on the bill, and whose it is.
     */
    private function place(Bill $bill): string
    {
        $sessions = $bill->sessions()->with('station')->get();
        $tables = $sessions->pluck('station.name')->unique()->implode(', ') ?: 'Café';
        $who = $bill->customer?->name ?: $sessions->pluck('customer_name')->filter()->first();

        return $who ? "{$tables} · {$who}" : $tables;
    }
}
