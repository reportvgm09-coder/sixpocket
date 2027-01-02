<?php

namespace App\Livewire\Concerns;

use App\Billing\BillSummary;
use App\Counter\ChooseWhoPays;
use App\Counter\CounterBoard;
use App\Counter\CounterException;
use App\Credit\Balance;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Payment;
use App\Models\PlaySession;
use App\Models\SessionPlayer;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Closing a members match: who pays, then what each of them still owes the
 * drawer.
 */
trait ClosesMatches
{
    /** @var list<string> players paying */
    #[Locked]
    public array $payers = [];

    /** @var list<string> members among them who pay now, not on their account */
    #[Locked]
    public array $paysNow = [];

    /** @var array<string, string> café line => the player who had it; blank is shared */
    public array $lineFor = [];

    /** The bill whose one payer was just chosen, so it can be paid. */
    #[Locked]
    public ?string $chosenBillId = null;

    /**
     * Opens a bill at the step it is at: who pays, who still has to, or the
     * bill itself.
     */
    private function showBill(Bill $bill): void
    {
        if ($bill->status === Bill::SPLIT || ($bill->split_from_id !== null && $bill->isOpen())) {
            $this->open('split', bill: $bill->splitFrom ?? $bill);
        } elseif ($this->needsPayers($bill)) {
            $this->open('who-pays', bill: $bill);
            $this->payers = $this->billPlayers($bill)->pluck('id')->all();
            $this->reset('paysNow');
            $this->lineFor = $this->itemsOf($bill, $this->payers);
        } else {
            $this->showWholeBill($bill);
        }
    }

    private function showWholeBill(Bill $bill): void
    {
        $this->open('bill', bill: $bill);
        $this->reset('discountType', 'discountValue', 'discountReason', 'split', 'buyerGstin', 'buyerName', 'cancelBillReason', 'customerPhone');
    }

    /** A members match, stopped, with nobody chosen to pay yet. */
    private function needsPayers(Bill $bill): bool
    {
        return $bill->isOpen() && $bill->split_from_id === null && $this->chosenBillId !== $bill->id
            && $bill->sessions()->where('match_kind', PlaySession::MEMBERS)->exists()
            && $bill->sessions()->whereNull('ended_at')->doesntExist();
    }

    /** @return Collection<int, SessionPlayer> */
    private function billPlayers(Bill $bill): Collection
    {
        return $bill->sessions()->with('players.customer.memberships', 'players.session')->get()->flatMap->players->values();
    }

    /**
     * What to call each player: two guests are told apart by number.
     *
     * @param  Collection<int, SessionPlayer>  $players
     * @return array<string, string> by player id
     */
    private static function playerNames(Collection $players): array
    {
        $guests = $players->filter(fn (SessionPlayer $p) => $p->name() === 'Guest')->pluck('id')->values();

        return $players->mapWithKeys(fn (SessionPlayer $p) => [
            $p->id => $p->name().($guests->count() > 1 && $guests->contains($p->id) ? ' '.($guests->search($p->id) + 1) : ''),
        ])->all();
    }

    /**
     * The café items added for these players.
     *
     * @param  list<string>  $playerIds
     * @return array<string, string> line => player
     */
    private function itemsOf(Bill $bill, array $playerIds): array
    {
        return $bill->lines()->where('type', BillLine::CAFE)->whereIn('session_player_id', $playerIds)->pluck('session_player_id', 'id')->all();
    }

    public function togglePayer(string $playerId): void
    {
        if (! in_array($playerId, $this->payers, true)) {
            $this->lineFor = array_filter($this->lineFor) + $this->itemsOf($this->bill($this->billId), [$playerId]);
        }
        $this->payers = in_array($playerId, $this->payers, true) ? array_values(array_diff($this->payers, [$playerId])) : [...$this->payers, $playerId];
        $this->lineFor = array_filter($this->lineFor, fn ($id) => in_array($id, $this->payers, true));
    }

    public function togglePaysNow(string $playerId): void
    {
        $this->paysNow = in_array($playerId, $this->paysNow, true) ? array_values(array_diff($this->paysNow, [$playerId])) : [...$this->paysNow, $playerId];
    }

    /** The bill itself: its café items and discount. */
    public function editBill(): void
    {
        $this->showWholeBill($this->bill($this->billId));
    }

    public function confirmWhoPays(int $shownTotal): void
    {
        $bill = $this->bill($this->billId);
        $payers = $this->billPlayers($bill)->whereIn('id', $this->payers)->map(fn (SessionPlayer $p) => [
            'player_id' => $p->id, 'on_account' => ! $p->isGuest() && ! in_array($p->id, $this->paysNow, true),
        ])->values()->all();

        $this->perform('who_pays', [
            'bill_id' => $bill->id, 'payers' => $payers, 'line_for' => array_filter($this->lineFor), 'total' => $shownTotal,
        ], 'afterWhoPays');
    }

    private function afterWhoPays(array $done): void
    {
        $bill = $this->bill($done['bill_id']);
        $this->chosenBillId = $bill->status === Bill::SPLIT ? null : $bill->id;
        $this->showBill($bill);
        $this->toast($done['text']);
    }

    public function payShare(string $billId, string $method, int $shownTotal): void
    {
        $this->perform('pay', ['bill_id' => $this->bill($billId)->id, 'payments' => [$method => $shownTotal], 'total' => $shownTotal], 'say');
    }

    /** Non-members pay it as one bill. */
    public function payAsOne(): void
    {
        $this->chosenBillId = $this->bill($this->billId)->id;
    }

    /** Back to asking: one bill, or split. */
    public function askHowToPay(): void
    {
        $this->chosenBillId = null;
    }

    public function splitByPlayer(int $shownTotal): void
    {
        $this->perform('split_by_player', ['bill_id' => $this->bill($this->billId)->id, 'total' => $shownTotal], 'afterWhoPays');
    }

    public function undoSplit(): void
    {
        $this->perform('undo_split', ['bill_id' => $this->bill($this->billId)->id], 'afterUndoSplit');
    }

    private function afterUndoSplit(array $done): void
    {
        $this->showBill($this->bill($done['bill_id']));
        $this->toast($done['text']);
    }

    // ---------- what the sheets show ----------

    /** @return array<string, mixed> */
    private function whoPaysData($now): array
    {
        $bill = Bill::where('club_id', $this->club()->id)->find($this->billId);
        if (! $bill || ! $this->needsPayers($bill)) {
            // Someone else finished it meanwhile.
            $bill ? $this->showBill($bill) : $this->closeSheet();

            return $this->sheetData([], $now);
        }

        $players = $this->billPlayers($bill);
        $names = self::playerNames($players);
        $summary = BillSummary::for($bill, $now);
        $paying = $players->whereIn('id', $this->payers)->values();
        $shares = $problem = null;
        try {
            $shares = $paying->isEmpty() ? [] : $paying->pluck('id')->combine(ChooseWhoPays::preview($bill, $paying, array_filter($this->lineFor)))->all();
        } catch (CounterException $e) {
            $problem = $e->getMessage();
        }

        $limit = (int) $this->club()->credit_limit_paise;

        return [
            'bill' => $bill,
            'label' => CounterBoard::label($bill),
            'summary' => $summary,
            'timePaise' => array_sum(array_column(array_filter($summary['lines'], fn ($l) => $l['type'] === BillLine::TIME), 'amount_paise')),
            'cafe' => array_values(array_filter($summary['lines'], fn ($l) => $l['type'] === BillLine::CAFE)),
            'kitchen' => $this->kitchenData($bill),
            'problem' => $problem,
            'paying' => $paying,
            'names' => $names,
            'rows' => $players->map(function (SessionPlayer $p) use ($shares, $limit, $names) {
                $share = $shares[$p->id] ?? null;
                $member = ! $p->isGuest() && $p->customer->isMember($this->club()->id);

                return [
                    'id' => $p->id, 'name' => $names[$p->id], 'team' => $p->team, 'share' => $share,
                    'member' => $member ? $p->customer->memberLabel($this->club()->id) : null,
                    'account' => match (true) {
                        ! $member => 'never',
                        $share !== null && Balance::of($this->club(), $p->customer) + $share > $limit => 'over',
                        in_array($p->id, $this->paysNow, true) => 'now',
                        default => 'account',
                    },
                ];
            })->all(),
        ];
    }

    private function splitData($now): array
    {
        $bill = Bill::where('club_id', $this->club()->id)->find($this->billId);
        if (! $bill || $bill->status !== Bill::SPLIT) {
            $bill ? $this->showBill($bill) : $this->closeSheet();

            return $this->sheetData([], $now);
        }

        $shares = $bill->shares()->with('payments', 'customer.memberships')->get()->map(function (Bill $share) {
            $member = (bool) $share->customer?->isMember($share->club_id);

            return [
                'id' => $share->id, 'name' => $share->customer_name ?? 'Guest', 'open' => $share->isOpen(),
                'member' => $member ? $share->customer->memberLabel($share->club_id) : null,
                'total' => $share->isOpen() ? BillSummary::for($share)['total_paise'] : $share->total_paise,
                'balance' => $share->customer ? Balance::of($this->club(), $share->customer) : 0,
                'how' => $share->isCancelled() ? 'Cancelled' : $share->payments->map(fn (Payment $p) => $p->method === 'credit' ? 'On account' : Payment::METHODS[$p->method])->unique()->join(' + '),
                'account' => $member && $share->isOpen()
                    && Balance::of($this->club(), $share->customer) + BillSummary::for($share)['total_paise'] <= (int) $this->club()->credit_limit_paise,
            ];
        });

        return [
            'bill' => $bill, 'label' => CounterBoard::label($bill), 'kitchen' => $this->kitchenData($bill),
            'shares' => $shares->all(), 'toPay' => $shares->where('open', true)->count(),
        ];
    }
}
