<?php

namespace App\Models;

use App\Enums\Role;
use App\Sync\RecordsSync;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'phone', 'password', 'active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, RecordsSync;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Club, $this>
     */
    public function clubs(): BelongsToMany
    {
        return $this->belongsToMany(Club::class)->withPivot('role')->withTimestamps();
    }

    /**
     * This user's role at a club, or null if they have none there.
     */
    /**
     * Only an active owner of this site's club reaches the owner pages.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->active && $this->roleIn(Club::current()) === Role::Owner;
    }

    public function roleIn(Club $club): ?Role
    {
        $membership = $this->clubs()->whereKey($club->getKey())->first();

        return $membership ? Role::tryFrom($membership->pivot->role) : null;
    }
}
