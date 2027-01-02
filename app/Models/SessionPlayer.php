<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One player in a members match; no customer means a guest. A non-members
 * match has them only to say whose a café item is: "Player 1", "Player 2".
 */
#[Fillable(['club_id', 'play_session_id', 'position', 'team', 'customer_id'])]
class SessionPlayer extends Model
{
    use HasUlids, RecordsSync;

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /** Someone whose details were deleted is a guest from then on. */
    public function isGuest(): bool
    {
        return $this->customer?->phone === null;
    }

    public function name(): string
    {
        if ($this->session->match_kind !== PlaySession::MEMBERS) {
            return "Player {$this->position}";
        }

        return $this->isGuest() ? 'Guest' : $this->customer->displayName();
    }

    /** The first name; a number is kept whole. */
    public function shortName(): string
    {
        return $this->isGuest() || $this->customer->name === Customer::UNNAMED ? $this->name() : Str::before($this->name(), ' ');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<PlaySession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(PlaySession::class, 'play_session_id');
    }
}
