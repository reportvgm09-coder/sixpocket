<?php

namespace App\Credit;

use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Customer;
use Illuminate\Support\Collection;

/**
 * What customers owe a club: the sum of their entries. Below zero, the club
 * owes them.
 */
final class Balance
{
    public static function of(Club $club, Customer $customer): int
    {
        return (int) CreditEntry::where('club_id', $club->id)->where('customer_id', $customer->id)->sum('amount_paise');
    }

    /**
     * The same, for use after taking the customer's lock inside a longer
     * transaction: a plain read there can still see the balance from before
     * the wait.
     */
    public static function locked(Club $club, Customer $customer): int
    {
        return (int) CreditEntry::where('club_id', $club->id)->where('customer_id', $customer->id)->lockForUpdate()->sum('amount_paise');
    }

    /**
     * @return Collection<int, int> customer id => paise, without the settled
     */
    public static function owing(Club $club): Collection
    {
        return CreditEntry::where('club_id', $club->id)->toBase()
            ->selectRaw('customer_id, SUM(amount_paise) as balance')->groupBy('customer_id')
            ->pluck('balance', 'customer_id')
            ->map(fn ($paise) => (int) $paise)
            ->filter();
    }
}
