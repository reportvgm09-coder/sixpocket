<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'bill_id', 'type', 'description', 'session_segment_id', 'menu_item_id', 'session_player_id', 'qty', 'sent_qty', 'unit_paise', 'total_paise',
    'minutes', 'tax_category_id', 'discount_share_paise', 'tax_rate_bp', 'hsn_sac', 'taxable_paise', 'cgst_paise', 'sgst_paise',
])]
class BillLine extends Model
{
    use HasUlids, RecordsSync;

    public const TIME = 'time';

    public const CAFE = 'cafe';

    protected function casts(): array
    {
        return [
            'qty' => 'integer', 'sent_qty' => 'integer', 'unit_paise' => 'integer', 'total_paise' => 'integer', 'minutes' => 'integer',
            'discount_share_paise' => 'integer', 'tax_rate_bp' => 'integer',
            'taxable_paise' => 'integer', 'cgst_paise' => 'integer', 'sgst_paise' => 'integer',
        ];
    }

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /** @return BelongsTo<TaxCategory, $this> */
    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }
}
