<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A phone or computer a member is signed in on. Kept apart from staff logins.
 */
#[Fillable(['membership_id', 'phone', 'token_hash', 'last_seen_at', 'expires_at'])]
class MemberLogin extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['last_seen_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
