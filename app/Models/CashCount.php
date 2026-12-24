<?php

namespace App\Models;

use App\Support\Money;
use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A count of the cash drawer, with the figures it was counted against.
 */
#[Fillable(['club_id', 'counted_at', 'counted_by', 'since_at', 'float_paise', 'cash_in_paise', 'repayments_paise', 'paid_out_paise', 'expected_paise', 'counted_paise', 'left_paise', 'note'])]
class CashCount extends Model
{
    use HasUlids, RecordsSync;

    protected function casts(): array
    {
        return [
            'counted_at' => 'immutable_datetime',
            'since_at' => 'immutable_datetime',
            'float_paise' => 'integer',
            'cash_in_paise' => 'integer',
            'repayments_paise' => 'integer',
            'paid_out_paise' => 'integer',
            'expected_paise' => 'integer',
            'counted_paise' => 'integer',
            'left_paise' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    /**
     * Counted minus expected: below zero is short, above zero is over.
     */
    public function differencePaise(): int
    {
        return $this->counted_paise - $this->expected_paise;
    }

    /**
     * Cash taken out of the drawer at the count, for the safe or the bank.
     */
    /** "₹40 short", "₹40 over" or "Matches". */
    public function differenceText(): string
    {
        $difference = $this->differencePaise();

        return match (true) {
            $difference < 0 => Money::format(-$difference).' short',
            $difference > 0 => Money::format($difference).' over',
            default => 'Matches',
        };
    }

    public function handedOverPaise(): int
    {
        return $this->counted_paise - $this->left_paise;
    }
}
