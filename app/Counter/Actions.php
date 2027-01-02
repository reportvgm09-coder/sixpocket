<?php

namespace App\Counter;

use App\Billing\BillSummary;
use App\Billing\Discount;
use App\Enums\PlayerMode;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Club;
use App\Models\MenuItem;
use App\Models\PlaySession;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * What staff can do to a table and its bill, by name, so the counter and the
 * website's request to the club PC run exactly the same thing. The input is
 * plain values that travel as JSON.
 */
final class Actions
{
    public const COUNTER = 'counter';

    public const WEBSITE = 'website';

    private const HANDLERS = [
        'start' => 'start',
        'players' => 'players',
        'stop' => 'stop',
        'who_pays' => 'whoPays',
        'split_by_player' => 'splitByPlayer',
        'undo_split' => 'undoSplit',
        'add_item' => 'addItem',
        'remove_item' => 'removeItem',
        'discount' => 'discount',
        'clear_discount' => 'clearDiscount',
        'customer' => 'customer',
        'pay' => 'pay',
    ];

    /**
     * @param  array<string, mixed>  $input
     * @param  CarbonInterface  $at  when the button was pressed
     * @param  string  $from  self::COUNTER or self::WEBSITE
     * @return array<string, mixed> plain values: what the screen says next
     */
    public function run(string $name, array $input, User $by, CarbonInterface $at, string $from = self::COUNTER): array
    {
        $handler = self::HANDLERS[$name] ?? throw new CounterException('The club PC app can’t do that yet. Update it.');

        return $this->{$handler}(Club::current(), $input, $by, $at, $from);
    }

    private function start(Club $club, array $in, User $by, CarbonInterface $at, string $from): array
    {
        $station = $club->stations()->findOrFail($in['station_id'] ?? null);
        $session = app(StartMatch::class)->handle($station, $by, new MatchStart(
            match: (string) ($in['match'] ?? ''),
            bookingId: $in['booking_id'] ?? null,
            code: $in['code'] ?? null,
            codeSkipped: (bool) ($in['code_skipped'] ?? false),
            lateArrival: (bool) ($in['late_arrival'] ?? false),
            players: self::customers($in),
            mode: PlayerMode::tryFrom((string) ($in['mode'] ?? '')),
            minutes: (int) ($in['minutes'] ?? 0) ?: null,
            until: isset($in['until']) ? CarbonImmutable::parse($in['until']) : null,
            allowClash: (bool) ($in['allow_clash'] ?? false),
            at: $at,
        ), $from);

        $who = $session->match_kind === PlaySession::MEMBERS ? $session->playersLabel() : $session->customer_name;

        return ['text' => "{$station->name} started".($who ? " · {$who}" : '').'.'];
    }

    private function players(Club $club, array $in, User $by): array
    {
        $session = PlaySession::where('club_id', $club->id)->findOrFail($in['session_id'] ?? null);
        app(MatchPlayers::class)->set($session, self::customers($in), $by);

        return ['text' => 'Players changed: '.$session->fresh()->playersLabel().'.'];
    }

    private function stop(Club $club, array $in, User $by, CarbonInterface $at): array
    {
        $session = PlaySession::where('club_id', $club->id)->with('station')->findOrFail($in['session_id'] ?? null);
        $bill = app(StopSession::class)->handle($session, $by, $at);

        return ['bill_id' => $bill->id, 'text' => "{$session->station->name} stopped."];
    }

    private function whoPays(Club $club, array $in, User $by): array
    {
        $bill = self::bill($club, $in);
        $payers = array_map(fn (array $p) => new Payer((string) $p['player_id'], (bool) $p['on_account']), array_values((array) ($in['payers'] ?? [])));
        $bills = app(ChooseWhoPays::class)->handle($bill, $payers, (array) ($in['line_for'] ?? []), (int) ($in['total'] ?? -1), $by);

        return ['bill_id' => $bill->id, 'text' => match (true) {
            count($bills) > 1 => 'Split between '.count($bills).'.',
            $bills[0]->status === Bill::PAID => 'Paid · '.$bills[0]->invoice_number,
            default => ($bills[0]->customer_name ?? 'The guest').' pays now.',
        }];
    }

    private function splitByPlayer(Club $club, array $in, User $by): array
    {
        $bill = self::bill($club, $in);
        app(SplitByPlayer::class)->handle($bill, (int) ($in['total'] ?? -1), $by);

        return ['bill_id' => $bill->id, 'text' => 'Split between Player 1 and Player 2.'];
    }

    private function undoSplit(Club $club, array $in, User $by): array
    {
        return ['bill_id' => app(UndoSplit::class)->handle(self::bill($club, $in), $by)->id, 'text' => 'The split is undone.'];
    }

    private function addItem(Club $club, array $in, User $by): array
    {
        $item = MenuItem::where('club_id', $club->id)->findOrFail($in['item_id'] ?? null);
        app(AddMenuItem::class)->handle(self::bill($club, $in), $item, $by, playerId: $in['player_id'] ?? null);

        return [];
    }

    private function removeItem(Club $club, array $in, User $by): array
    {
        $line = BillLine::whereKey($in['line_id'] ?? null)->whereHas('bill', fn ($q) => $q->where('club_id', $club->id))->first()
            ?? throw new CounterException('That item has already been removed.');
        app(RemoveOneItem::class)->handle($line, $by);

        return [];
    }

    private function discount(Club $club, array $in, User $by): array
    {
        $value = (int) ($in['value'] ?? 0);
        if ($value < 1 || (($in['type'] ?? '') === 'percent' && $value > 100)) {
            throw new CounterException('Enter the discount.');
        }
        app(ApplyDiscount::class)->handle(self::bill($club, $in), Discount::from($in['type'] ?? null, $value), $in['reason'] ?? null, $by);

        return ['text' => 'Discount added.'];
    }

    private function clearDiscount(Club $club, array $in, User $by): array
    {
        app(ApplyDiscount::class)->handle(self::bill($club, $in), null, null, $by);

        return [];
    }

    /** A blank number takes the customer off. */
    private function customer(Club $club, array $in, User $by): array
    {
        app(SetBillCustomer::class)->handle(self::bill($club, $in), (string) ($in['phone'] ?? ''), null, $by);

        return [];
    }

    /** "total" is what the person saw: a bill changed since is refused, not paid at the new amount. */
    private function pay(Club $club, array $in, User $by, CarbonInterface $at, string $from): array
    {
        $bill = self::bill($club, $in);

        return DB::transaction(function () use ($bill, $in, $by, $from) {
            $total = BillSummary::for(Locks::openBill($bill))['total_paise'];
            if (! isset($in['total']) || (int) $in['total'] !== $total) {
                throw new CounterException('The bill is now '.Money::format($total).'. Check it again.');
            }
            $paid = app(PayBill::class)->handle($bill, (array) ($in['payments'] ?? []), $by, $in['buyer_gstin'] ?? null, $in['buyer_name'] ?? null, $from === self::WEBSITE ? $from : null);

            return ['bill_id' => $paid->id, 'text' => "Paid · {$paid->invoice_number}"];
        });
    }

    private static function bill(Club $club, array $in): Bill
    {
        return Bill::where('club_id', $club->id)->find($in['bill_id'] ?? null)
            ?? throw new CounterException('That bill isn’t there any more.');
    }

    /** @return list<?int> null is a guest */
    private static function customers(array $in): array
    {
        return array_map(fn ($id) => $id === null ? null : (int) $id, array_values((array) ($in['players'] ?? [])));
    }
}
