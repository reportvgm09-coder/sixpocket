<?php

namespace App\Credit;

use App\Counter\CounterException;
use App\Models\Activity;
use App\Models\CashCount;
use App\Models\CreditEntry;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Takes back a repayment recorded by mistake: the only way an entry goes.
 */
final class UndoRepayment
{
    public const MINUTES = 10;

    public function handle(CreditEntry $entry, User $by, CarbonInterface $now): void
    {
        if (! self::recent($entry, $by, $now)) {
            throw new CounterException('Only a repayment you took in the last 10 minutes can be undone.');
        }
        if (self::counted($entry)) {
            throw new CounterException('This repayment is already in a cash count.');
        }

        DB::transaction(function () use ($entry, $by) {
            Activity::record('credit.repayment_undone', $entry, $by, [
                'customer' => $entry->customer->displayName(), 'amount_paise' => -$entry->amount_paise, 'method' => $entry->method,
            ]);
            $entry->delete();
        });
    }

    /** Whether the counter should offer Undo. */
    public static function offered(CreditEntry $entry, User $by, CarbonInterface $now): bool
    {
        return self::recent($entry, $by, $now) && ! self::counted($entry);
    }

    private static function recent(CreditEntry $entry, User $by, CarbonInterface $now): bool
    {
        return $entry->type === CreditEntry::REPAYMENT && $entry->source === CreditEntry::COUNTER
            && $entry->user_id === $by->id && $entry->created_at->gte($now->copy()->subMinutes(self::MINUTES));
    }

    private static function counted(CreditEntry $entry): bool
    {
        return $entry->method === 'cash'
            && CashCount::where('club_id', $entry->club_id)->where('counted_at', '>=', $entry->created_at)->exists();
    }
}
