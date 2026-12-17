<?php

namespace App\Models;

use App\Enums\Game;
use App\Enums\PlayerMode;
use App\Support\InUse;
use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['club_id', 'game', 'number', 'name', 'active', 'map_x', 'map_y', 'map_w', 'map_h', 'rotation', 'label_side', 'sort'])]
class Station extends Model
{
    use RecordsSync;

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

    /** @return HasMany<PlaySession, $this> */
    /**
     * Played or booked ever: it can only be switched off, not deleted.
     */
    public function inUse(): bool
    {
        return InUse::by('station_id', $this->id, ['bookings', 'play_sessions', 'session_segments', 'station_blocks']);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PlaySession::class);
    }

    /** @return HasMany<StationBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(StationBlock::class);
    }

    /**
     * The session running on this station now, if any.
     */
    public function openSession(): ?PlaySession
    {
        return $this->sessions()->whereNull('ended_at')->first();
    }

    /**
     * The block in force now, if any. A block with no end lasts until
     * staff lift it.
     */
    public function activeBlock(): ?StationBlock
    {
        return $this->blocks()
            ->where('starts_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->latest('starts_at')
            ->first();
    }

    public function isFree(): bool
    {
        return $this->active && ! $this->openSession() && ! $this->activeBlock();
    }
}
