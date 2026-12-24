<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\CashCount;
use App\Models\Club;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Staff count the drawer and say how much they leave in it for the next
 * shift (admin design, 8.2). The count keeps the figures it was checked
 * against, and starts a new period.
 */
final class CountCash
{
    public function handle(Club $club, int $countedPaise, int $leftPaise, ?string $note, User $by, CarbonInterface $now): CashCount
    {
        if ($countedPaise < 0 || $leftPaise < 0) {
            throw new CounterException('Enter the cash counted and left in rupees.');
        }

        if ($leftPaise > $countedPaise) {
            throw new CounterException('The cash left in the drawer can’t be more than you counted.');
        }

        $drawer = CashDrawer::now($club, $now);
        $note = trim((string) $note);

        $count = CashCount::create([
            'club_id' => $club->id,
            'counted_at' => $now,
            'counted_by' => $by->id,
            'since_at' => $drawer['since'],
            'float_paise' => $drawer['float_paise'],
            'cash_in_paise' => $drawer['cash_in_paise'],
            'repayments_paise' => $drawer['repaid_paise'],
            'paid_out_paise' => $drawer['paid_out_paise'],
            'expected_paise' => $drawer['expected_paise'],
            'counted_paise' => $countedPaise,
            'left_paise' => $leftPaise,
            'note' => $note === '' ? null : mb_substr($note, 0, 200),
        ]);

        Activity::record('cash.counted', $count, $by, [
            'expected_paise' => $count->expected_paise,
            'counted_paise' => $countedPaise,
        ]);

        return $count;
    }
}
