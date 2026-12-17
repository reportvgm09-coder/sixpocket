<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What an expense was for (rent, electricity…). Written on the website and
 * sent down to the PC for its paid-outs.
 */
#[Fillable(['club_id', 'name', 'sort', 'hidden'])]
class ExpenseCategory extends Model
{
    use RecordsSync;

    protected function casts(): array
    {
        return ['sort' => 'integer', 'hidden' => 'boolean'];
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function inUse(): bool
    {
        return $this->expenses()->exists();
    }
}
