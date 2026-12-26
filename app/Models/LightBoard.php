<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One relay board on the club's network, known to the club PC only. The
 * password is stored sealed (SecretBox).
 */
#[Fillable(['name', 'address', 'password', 'checked_at', 'last_answered_at', 'last_error'])]
class LightBoard extends Model
{
    public const RELAYS = [1, 2, 3, 4];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'last_answered_at' => 'datetime'];
    }

    /** @return HasMany<LightChannel, $this> */
    public function channels(): HasMany
    {
        return $this->hasMany(LightChannel::class)->orderBy('relay');
    }
}
