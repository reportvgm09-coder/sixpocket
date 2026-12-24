<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to what a customer owes a club. The amount is signed: a bill on
 * credit and a refund add to it, everything else takes from it.
 */
#[Fillable(['id', 'club_id', 'customer_id', 'type', 'amount_paise', 'method', 'bill_id', 'note', 'user_id', 'source'])]
class CreditEntry extends Model
{
    use HasUlids, RecordsSync;

    public const CHARGE = 'charge';

    public const REPAYMENT = 'repayment';

    public const WRITE_OFF = 'writeoff';

    public const CANCEL = 'cancel';

    public const REFUND = 'refund';

    public const COUNTER = 'counter';

    public const PANEL = 'panel';

    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card'];

    protected function casts(): array
    {
        return ['amount_paise' => 'integer'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }
}
