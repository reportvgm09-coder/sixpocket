<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['club_id', 'name', 'rate_bp', 'hsn_sac'])]
class TaxCategory extends Model
{
    protected function casts(): array
    {
        return ['rate_bp' => 'integer'];
    }

    public function isReady(): bool
    {
        return $this->rate_bp !== null && filled($this->hsn_sac);
    }
}
