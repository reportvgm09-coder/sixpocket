<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A club PC paired with the website. Only a hash of its token is stored.
 */
#[Fillable(['club_id', 'name', 'token_hash', 'app_version', 'last_seen_at', 'caught_up_at', 'pending', 'revoked_at'])]
class Hub extends Model
{
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'caught_up_at' => 'datetime',
            'revoked_at' => 'datetime',
            'pending' => 'integer',
        ];
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
