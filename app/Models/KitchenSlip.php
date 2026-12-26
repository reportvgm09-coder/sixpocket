<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One order or cancellation as it was (or should have been) printed for the
 * kitchen. Kept on the club PC only.
 */
#[Fillable(['club_id', 'bill_id', 'business_day', 'number', 'kind', 'items', 'place', 'note', 'user_id', 'printed_at', 'dismissed_at'])]
class KitchenSlip extends Model
{
    use HasUlids;

    public const ORDER = 'order';

    public const CANCEL = 'cancel';

    protected function casts(): array
    {
        return [
            'business_day' => 'date:Y-m-d',
            'number' => 'integer',
            'items' => 'array',
            'printed_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
