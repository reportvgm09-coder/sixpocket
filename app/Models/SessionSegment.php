<?php

namespace App\Models;

use App\Enums\PlayerMode;
use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of a session at one station and one rate. A PS5 player switch or a
 * move to another station starts a new part.
 */
#[Fillable(['play_session_id', 'station_id', 'mode', 'rate_paise_per_hour', 'tax_category_id', 'started_at', 'ended_at'])]
class SessionSegment extends Model
{
    use HasUlids, RecordsSync;

    protected function casts(): array
    {
        return [
            'mode' => PlayerMode::class,
            'rate_paise_per_hour' => 'integer',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Station, $this> */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    /** @return BelongsTo<TaxCategory, $this> */
    public function taxCategory(): BelongsTo
    {
        return $this->belongsTo(TaxCategory::class);
    }

    public function label(): string
    {
        return $this->mode ? "{$this->station->name} · {$this->mode->label()}" : $this->station->name;
    }
}
