<?php

namespace App\Counter;

use App\Billing\BillSummary;
use App\Billing\SplitMath;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\PlaySession;
use App\Models\SessionPlayer;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Closes a members match: one player takes the whole bill, or it is split
 * and each payer gets a bill of their own. A member's goes on their account
 * at once, unless they pay now or it would pass the limit; a guest always
 * pays now.
 */
final class ChooseWhoPays
{
    public function __construct(private PayBill $pay) {}

    /**
     * @param  list<Payer>  $payers
     * @param  array<string, string>  $lineFor  café line id => the player who had it; the rest is shared
     * @param  int  $shownTotal  the total staff saw, in paise
     * @return list<Bill> the payers' bills, in the players' order
     */
    public function handle(Bill $bill, array $payers, array $lineFor, int $shownTotal, User $by): array
    {
        return DB::transaction(function () use ($bill, $payers, $lineFor, $shownTotal, $by) {
            $bill = Locks::editableBill($bill);
            $sessions = $bill->sessions()->with('station', 'players.customer')->get();
            if ($running = $sessions->firstWhere('ended_at', null)) {
                throw new CounterException("Stop {$running->station->name} first.");
            }

            [$players, $onAccount] = self::payers($sessions, $payers);

            $summary = BillSummary::for($bill);
            if ($summary['total_paise'] !== $shownTotal) {
                throw new CounterException('The bill is now '.Money::format($summary['total_paise']).'. Check it again.');
            }

            $bills = $players->count() === 1
                ? [self::giveTo($bill, $players->first())]
                : $this->split($bill, $players, $lineFor, $summary['discount_paise'], $by);

            foreach ($players->values() as $i => $player) {
                if ($onAccount[$player->id]) {
                    $bills[$i] = $this->putOnAccount($bills[$i], $by);
                }
            }

            return $bills;
        });
    }

    /**
     * @param  Collection<int, PlaySession>  $sessions
     * @param  list<Payer>  $payers
     * @return array{0: Collection<int, SessionPlayer>, 1: array<string, bool>}
     */
    private static function payers(Collection $sessions, array $payers): array
    {
        $onAccount = [];
        foreach ($payers as $payer) {
            $onAccount[$payer->playerId] = $payer->onAccount;
        }
        $players = $sessions->flatMap->players->filter(fn (SessionPlayer $p) => array_key_exists($p->id, $onAccount))->values();
        if ($players->isEmpty()) {
            throw new CounterException('Choose who pays.');
        }
        if ($players->count() !== count($onAccount)) {
            throw new CounterException('The players have changed. Check who pays again.');
        }
        if ($players->contains(fn (SessionPlayer $p) => $p->isGuest() && $onAccount[$p->id])) {
            throw new CounterException('A guest pays now.');
        }

        return [$players, $onAccount];
    }

    /** The bill in this player's name, and nobody else's. */
    private static function giveTo(Bill $bill, SessionPlayer $player): Bill
    {
        $bill->update(['customer_id' => $player->isGuest() ? null : $player->customer_id, 'customer_name' => $player->isGuest() ? null : $player->name()]);

        return $bill->fresh('lines');
    }

    /**
     * @param  Collection<int, SessionPlayer>  $players
     * @param  array<string, string>  $lineFor
     * @return list<Bill>
     */
    private function split(Bill $bill, Collection $players, array $lineFor, int $discountPaise, User $by): array
    {
        $lines = $bill->lines()->get()->values();
        [$shares, $rows] = self::shares($lines, $players, $lineFor, $discountPaise);

        $bills = $players->map(fn (SessionPlayer $player, int $i) => self::share($bill, $player, $shares[$i], $lines, $rows, $by))->all();
        $bill->update(['status' => Bill::SPLIT]);
        Activity::record('bill.split', $bill, $by, [
            'between' => $players->map->name()->implode(', '), 'total_paise' => array_sum(array_column($shares, 'total_paise')),
        ]);

        return $bills;
    }

    /**
     * What each of these would pay, in paise, for the screen that asks.
     *
     * @param  Collection<int, SessionPlayer>  $players
     * @param  array<string, string>  $lineFor
     * @return list<int>
     */
    public static function preview(Bill $bill, Collection $players, array $lineFor): array
    {
        $summary = BillSummary::for($bill);
        if ($players->count() === 1) {
            return [$summary['total_paise']];
        }

        return array_column(self::shares($bill->lines()->get()->values(), $players->values(), $lineFor, $summary['discount_paise'])[0], 'total_paise');
    }

    /**
     * @param  Collection<int, BillLine>  $lines
     * @param  Collection<int, SessionPlayer>  $players
     * @param  array<string, string>  $lineFor
     * @return array{0: list<array{lines: array<int, int>, discount_paise: int, total_paise: int}>, 1: list<array{amount_paise: int, payer: ?int}>}
     */
    private static function shares(Collection $lines, Collection $players, array $lineFor, int $discountPaise): array
    {
        $numberOf = $players->pluck('id')->flip();
        $rows = $lines->map(function (BillLine $line) use ($lineFor, $numberOf) {
            $playerId = $lineFor[$line->id] ?? null;
            if ($playerId !== null && $line->type !== BillLine::CAFE) {
                throw new CounterException('Only café items can be given to one player.');
            }
            if ($playerId !== null && ! $numberOf->has($playerId)) {
                throw new CounterException("{$line->description} is for someone who isn’t paying.");
            }

            return ['amount_paise' => $line->total_paise, 'payer' => $playerId === null ? null : $numberOf[$playerId]];
        })->all();

        try {
            return [SplitMath::shares($rows, $discountPaise, $players->count()), $rows];
        } catch (InvalidArgumentException $e) {
            throw new CounterException($e->getMessage());
        }
    }

    /**
     * @param  array{lines: array<int, int>, discount_paise: int, total_paise: int}  $share
     * @param  Collection<int, BillLine>  $lines
     * @param  list<array{amount_paise: int, payer: ?int}>  $rows
     */
    private static function share(Bill $bill, SessionPlayer $player, array $share, Collection $lines, array $rows, User $by): Bill
    {
        $own = Bill::create([
            'club_id' => $bill->club_id, 'split_from_id' => $bill->id, 'status' => Bill::OPEN, 'opened_by' => $by->id,
            'customer_id' => $player->isGuest() ? null : $player->customer_id,
            'customer_name' => $player->name() === 'Guest' ? null : $player->name(), // or "Player 1"
            'discount_type' => $share['discount_paise'] ? 'amount' : null,
            'discount_value' => $share['discount_paise'] ?: null,
            'discount_reason' => $share['discount_paise'] ? $bill->discount_reason : null,
        ]);

        foreach ($share['lines'] as $l => $paise) {
            $line = $lines[$l];
            $whole = $rows[$l]['payer'] !== null;
            $qty = $whole ? $line->qty : 1;
            $own->lines()->create([
                'type' => $line->type,
                'description' => $whole ? $line->description : $line->description.($line->qty > 1 ? " × {$line->qty}" : '').' (shared)',
                'session_segment_id' => $line->session_segment_id, 'menu_item_id' => $line->menu_item_id,
                'qty' => $qty, 'sent_qty' => $qty, // the kitchen hears from the first bill only
                'unit_paise' => $whole ? $line->unit_paise : $paise, 'total_paise' => $paise,
                'tax_category_id' => $line->tax_category_id,
            ]);
        }

        return $own->fresh('lines');
    }

    /** On their account, or left open to be paid now when it can't go there. */
    private function putOnAccount(Bill $bill, User $by): Bill
    {
        try {
            return $this->pay->handle($bill, ['credit' => BillSummary::for($bill)['total_paise']], $by);
        } catch (CreditRefused) {
            return $bill;
        }
    }
}
