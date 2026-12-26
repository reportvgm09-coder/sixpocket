<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['club_id', 'name', 'sort', 'tax_category_id', 'kitchen'])]
class MenuCategory extends Model
{
    use RecordsSync;

    /** Whether its items go on a kitchen slip. */
    protected function casts(): array
    {
        return ['kitchen' => 'boolean'];
    }

    /** @return BelongsTo<TaxCategory, $this> */
    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }

    /** @return HasMany<MenuItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }

    public function inUse(): bool
    {
        return $this->items()->exists();
    }
}
