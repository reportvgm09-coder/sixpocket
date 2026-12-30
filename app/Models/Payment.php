<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['bill_id', 'method', 'amount_paise', 'user_id', 'taken_from'])]
class Payment extends Model
{
    use HasUlids, RecordsSync;

    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'credit' => 'On credit'];

    protected function casts(): array
    {
        return ['amount_paise' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
