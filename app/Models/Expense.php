<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money spent: recorded by the owner in the panel (kept on the website), or
 * paid out of the cash drawer at the counter (written on the PC, sent up).
 */
#[Fillable(['club_id', 'expense_category_id', 'spent_on', 'amount_paise', 'method', 'note', 'photo_path', 'recorded_by', 'source'])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory, HasUlids, RecordsSync;

    public const PANEL = 'panel';

    public const COUNTER = 'counter';

    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'bank' => 'Bank transfer', 'card' => 'Card'];

    protected function casts(): array
    {
        return ['spent_on' => 'immutable_date', 'amount_paise' => 'integer'];
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function fromCounter(): bool
    {
        return $this->source === self::COUNTER;
    }
}
