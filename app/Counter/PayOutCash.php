<?php

namespace App\Counter;

use App\Booking\OpeningHours;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;

/**
 * Cash taken from the drawer to pay for something (admin design, 8.1). Saved
 * at once, offline too, and sent up with the next sync.
 */
final class PayOutCash
{
    public function handle(Club $club, int $paise, int $categoryId, string $note, User $by): Expense
    {
        if ($paise <= 0) {
            throw new CounterException('Enter the amount paid out in rupees.');
        }

        $note = trim($note);
        if ($note === '') {
            throw new CounterException('Say what the cash was for.');
        }

        if (! ExpenseCategory::where('club_id', $club->id)->where('hidden', false)->whereKey($categoryId)->exists()) {
            throw new CounterException('Pick what the cash was for.');
        }

        $paidOut = Expense::create([
            'club_id' => $club->id,
            'expense_category_id' => $categoryId,
            'spent_on' => OpeningHours::businessDate($club, now())->toDateString(),
            'amount_paise' => $paise,
            'method' => 'cash',
            'note' => mb_substr($note, 0, 200),
            'recorded_by' => $by->id,
            'source' => Expense::COUNTER,
        ]);

        Activity::record('cash.paid_out', $paidOut, $by, ['amount_paise' => $paise]);

        return $paidOut;
    }
}
