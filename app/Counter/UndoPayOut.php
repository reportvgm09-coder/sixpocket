<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\CashCount;
use App\Models\Expense;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Takes back a paid-out recorded by mistake: only by the login that recorded
 * it, within 10 minutes, and before a cash count has taken it in. Older ones
 * stay, so the record can't be quietly changed later (admin design, 8.1).
 */
final class UndoPayOut
{
    public const MINUTES = 10;

    public function handle(Expense $paidOut, User $by, CarbonInterface $now): void
    {
        if (! $paidOut->fromCounter() || $paidOut->recorded_by !== $by->id
            || $paidOut->created_at->lt($now->copy()->subMinutes(self::MINUTES))) {
            throw new CounterException('Only a paid-out you recorded in the last 10 minutes can be undone.');
        }

        if (CashCount::where('club_id', $paidOut->club_id)->where('counted_at', '>=', $paidOut->created_at)->exists()) {
            throw new CounterException('This paid-out is already in a cash count.');
        }

        Activity::record('cash.paid_out_undone', $paidOut, $by, ['amount_paise' => $paidOut->amount_paise, 'note' => $paidOut->note]);
        $paidOut->delete();
    }
}
