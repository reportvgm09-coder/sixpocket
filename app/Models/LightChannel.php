<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The relay that switches one station's lamp or TV. `is_on` is what the
 * board last reported, or null when that isn't known.
 */
#[Fillable(['light_board_id', 'station_id', 'relay', 'is_on', 'hand_until', 'test_until'])]
class LightChannel extends Model
{
    protected function casts(): array
    {
        return [
            'station_id' => 'integer', 'relay' => 'integer', 'is_on' => 'boolean',
            'hand_until' => 'datetime', 'test_until' => 'datetime',
        ];
    }

    /** @return BelongsTo<LightBoard, $this> */
    public function board(): BelongsTo
    {
        return $this->belongsTo(LightBoard::class, 'light_board_id');
    }

    /** @return BelongsTo<Station, $this> */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function isPlayedOn(): bool
    {
        return PlaySession::where('station_id', $this->station_id)->whereNull('ended_at')->exists();
    }
}
