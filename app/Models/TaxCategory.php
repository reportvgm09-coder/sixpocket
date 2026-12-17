<?php

namespace App\Models;

use App\Support\InUse;
use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['club_id', 'name', 'rate_bp', 'hsn_sac'])]
class TaxCategory extends Model
{
    use RecordsSync;

    protected function casts(): array
    {
        return ['rate_bp' => 'integer'];
    }

    public function inUse(): bool
    {
        return InUse::by('tax_category_id', $this->id, ['rates', 'menu_categories', 'menu_items', 'session_segments', 'bill_lines']);
    }

    public function isReady(): bool
    {
        return $this->rate_bp !== null && filled($this->hsn_sac);
    }
}
