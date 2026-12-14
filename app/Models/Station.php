<?php

namespace App\Models;

use App\Enums\Game;
use App\Enums\PlayerMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['club_id', 'game', 'number', 'name', 'active', 'map_x', 'map_y', 'map_w', 'map_h', 'rotation', 'label_side', 'sort'])]
class Station extends Model
{
    protected function casts(): array
    {
        return [
            'game' => Game::class,
            'active' => 'boolean',
            'map_x' => 'integer', 'map_y' => 'integer', 'map_w' => 'integer', 'map_h' => 'integer',
        ];
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /**
     * The hourly rate for this station's game; PS5 is priced by players.
     */
    public function rateFor(?PlayerMode $mode): Rate
    {
        return Rate::where('club_id', $this->club_id)
            ->where('game', $this->game)
            ->where(fn ($q) => $this->game === Game::Ps5
                ? $q->where('mode', ($mode ?? PlayerMode::Single)->value)
                : $q->whereNull('mode'))
            ->firstOrFail();
    }
}
