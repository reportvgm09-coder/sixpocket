<?php

namespace App\Models;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['club_id', 'game', 'mode', 'paise_per_hour', 'tax_category_id'])]
class Rate extends Model
{
    use RecordsSync;

    protected function casts(): array
    {
        return ['game' => Game::class, 'mode' => PlayerMode::class, 'paise_per_hour' => 'integer'];
    }

    /** @return BelongsTo<TaxCategory, $this> */
    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }

    /**
     * "PS5 · 1 player", "Snooker".
     */
    public function label(): string
    {
        return $this->game->label().($this->mode ? ' · '.$this->mode->label() : '');
    }
}
