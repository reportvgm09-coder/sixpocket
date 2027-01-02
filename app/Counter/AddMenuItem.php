<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\MenuItem;
use App\Models\PlaySession;
use App\Models\SessionPlayer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds a café item to an open bill at today's menu price. A line already on
 * the bill keeps the price it was added at. On a table it can be for one
 * player, who then has a line of their own; otherwise it is shared.
 */
final class AddMenuItem
{
    /** @param  ?string  $playerId  a player's id, or "1" or "2" in a non-members match, whose players have no names */
    public function handle(Bill $bill, MenuItem $item, User $by, int $qty = 1, ?string $playerId = null): BillLine
    {
        if ($qty < 1) {
            throw new CounterException('Add at least one.');
        }

        return DB::transaction(function () use ($bill, $item, $by, $qty, $playerId) {
            $bill = Locks::editableBill($bill);
            $item = MenuItem::findOrFail($item->id);

            if ($item->club_id !== $bill->club_id) {
                throw new CounterException("{$item->name} isn't on this club's menu.");
            }
            if (! $item->available) {
                throw new CounterException("{$item->name} is not available right now.");
            }

            $player = $playerId === null ? null : self::player($bill, $playerId);

            $line = $bill->lines()
                ->where('menu_item_id', $item->id)
                ->where('unit_paise', $item->price_paise)
                ->where('session_player_id', $player?->id)
                ->first();

            if ($line) {
                $line->update(['qty' => $line->qty + $qty, 'total_paise' => ($line->qty + $qty) * $line->unit_paise]);
            } else {
                $line = $bill->lines()->create([
                    'type' => BillLine::CAFE,
                    'description' => $item->name,
                    'menu_item_id' => $item->id,
                    'session_player_id' => $player?->id,
                    'qty' => $qty,
                    'unit_paise' => $item->price_paise,
                    'total_paise' => $qty * $item->price_paise,
                    'tax_category_id' => $item->taxCategory()->id,
                ]);
            }

            Activity::record('bill.item_added', $bill, $by, ['item' => $item->name, 'qty' => $qty] + ($player ? ['for' => $player->name()] : []));

            return $line;
        });
    }

    private static function player(Bill $bill, string $id): SessionPlayer
    {
        $session = $bill->sessions()->latest('id')->first();
        if (in_array($id, ['1', '2'], true) && $session && $session->match_kind !== PlaySession::MEMBERS) {
            return SessionPlayer::firstOrCreate(
                ['play_session_id' => $session->id, 'position' => (int) $id],
                ['club_id' => $session->club_id],
            );
        }

        return SessionPlayer::whereKey($id)->whereIn('play_session_id', $bill->sessions()->select('id'))->first()
            ?? throw new CounterException('The players have changed. Choose who it’s for again.');
    }
}
