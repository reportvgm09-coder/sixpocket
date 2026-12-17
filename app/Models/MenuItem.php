<?php

namespace App\Models;

use App\Support\InUse;
use App\Sync\RecordsSync;
use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['club_id', 'menu_category_id', 'name', 'description', 'price_paise', 'veg', 'photo_path', 'available', 'on_website', 'sort', 'tax_category_id'])]
class MenuItem extends Model
{
    /** @use HasFactory<MenuItemFactory> */
    use HasFactory, RecordsSync;

    protected function casts(): array
    {
        return ['price_paise' => 'integer', 'veg' => 'boolean', 'available' => 'boolean', 'on_website' => 'boolean'];
    }

    /** @return BelongsTo<MenuCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    /**
     * The item's own tax category, or its menu category's.
     */
    public function taxCategory(): TaxCategory
    {
        return $this->tax_category_id
            ? TaxCategory::findOrFail($this->tax_category_id)
            : $this->category->taxCategory;
    }

    /**
     * Sold at least once: kept for old bills, so only hidden.
     */
    public function inUse(): bool
    {
        return InUse::by('menu_item_id', $this->id, ['bill_lines']);
    }
}
