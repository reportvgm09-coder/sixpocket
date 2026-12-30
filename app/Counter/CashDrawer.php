<?php

namespace App\Counter;

use App\Models\CashCount;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Expense;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What should be in the cash drawer (admin design, 8.2): the cash left at the
 * last count, plus cash payments since, minus paid-outs since. Before the
 * first count it starts from nothing.
 */
final class CashDrawer
{
    /**
     * @return array{since: ?CarbonImmutable, float_paise: int, cash_in_paise: int, repaid_paise: int, paid_out_paise: int, expected_paise: int, paid_outs: Collection<int, Expense>, website_cash: array<string, int>}
     */
    public static function now(Club $club, CarbonInterface $now): array
    {
        $last = CashCount::where('club_id', $club->id)->where('counted_at', '<=', $now)
            ->orderByDesc('counted_at')->orderByDesc('id')->first();
        $since = $last?->counted_at;

        // A cancelled bill's cash stays in: it is still in the drawer until a
        // refund is paid out.
        $cash = DB::table('payments')
            ->join('bills', 'bills.id', '=', 'payments.bill_id')
            ->where('bills.club_id', $club->id)
            ->where('payments.method', 'cash')
            ->when($since, fn ($q) => $q->where('payments.created_at', '>', $since))
            ->where('payments.created_at', '<=', $now);
        $cashIn = (int) (clone $cash)->sum('payments.amount_paise');
        // Taken on the website: whoever took it has to put it in the drawer.
        $website = $cash->where('payments.taken_from', Actions::WEBSITE)->join('users', 'users.id', '=', 'payments.user_id')
            ->groupBy('users.id', 'users.name')->orderBy('users.name')->selectRaw('users.name as name, sum(payments.amount_paise) as paise')
            ->get()->mapToGroups(fn ($row) => [$row->name => (int) $row->paise])->map->sum()->all();

        // Cash handed over at the counter towards what a customer owes.
        $repaid = -(int) CreditEntry::where('club_id', $club->id)
            ->where('type', CreditEntry::REPAYMENT)->where('method', 'cash')->where('source', CreditEntry::COUNTER)
            ->when($since, fn ($q) => $q->where('created_at', '>', $since))
            ->where('created_at', '<=', $now)
            ->sum('amount_paise');

        $paidOuts = Expense::with('category', 'recorder')
            ->where('club_id', $club->id)->where('source', Expense::COUNTER)
            ->when($since, fn ($q) => $q->where('created_at', '>', $since))
            ->where('created_at', '<=', $now)
            ->orderBy('created_at')->get();

        $float = $last?->left_paise ?? 0;
        $paidOut = (int) $paidOuts->sum('amount_paise');

        return [
            'since' => $since,
            'float_paise' => $float,
            'cash_in_paise' => $cashIn,
            'repaid_paise' => $repaid,
            'paid_out_paise' => $paidOut,
            'expected_paise' => $float + $cashIn + $repaid - $paidOut,
            'paid_outs' => $paidOuts,
            'website_cash' => $website,
        ];
    }
}
