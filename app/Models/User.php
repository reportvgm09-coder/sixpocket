<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\InUse;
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
            'signed_out_at' => 'datetime',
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
     * Only an active owner of this site's club reaches the owner pages.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->active && $this->roleIn(Club::current()) === Role::Owner;
    }

    /**
     * This user's role at a club, or null if they have none there.
     */
    public function roleIn(Club $club): ?Role
    {
        $membership = $this->clubs()->whereKey($club->getKey())->first();

        return $membership ? Role::tryFrom($membership->pivot->role) : null;
    }

    /**
     * Has done anything at a counter or on a booking: kept, so old bills and
     * the activity log still say who.
     */
    public function inUse(): bool
    {
        foreach ([
            'bills' => ['opened_by', 'closed_by', 'cancelled_by'],
            'play_sessions' => ['started_by', 'ended_by'],
            'payments' => ['user_id'],
            'station_blocks' => ['user_id'],
            'activity_log' => ['user_id'],
            'bookings' => ['created_by', 'cancelled_by'],
            'expenses' => ['recorded_by'],
            'cash_counts' => ['counted_by'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                if (InUse::by($column, $this->id, [$table])) {
                    return true;
                }
            }
        }

        return false;
    }
}
