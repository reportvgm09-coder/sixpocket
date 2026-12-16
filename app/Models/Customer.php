<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone who booked, known by their mobile number. Shared across clubs.
 */
#[Fillable(['phone', 'name', 'blocked_at', 'no_shows'])]
class Customer extends Model
{
    protected function casts(): array
    {
        return ['blocked_at' => 'immutable_datetime', 'no_shows' => 'integer'];
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
