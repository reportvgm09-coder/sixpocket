<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether a customer may play on credit at a club, and up to how much. Set by
 * the owner.
 */
#[Fillable(['club_id', 'customer_id', 'active', 'limit_paise'])]
class CreditAccount extends Model
{
    use RecordsSync;

    protected function casts(): array
    {
        return ['active' => 'boolean', 'limit_paise' => 'integer'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
