<?php

namespace App\Models;

use App\Support\IndianMobile;
use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Someone who booked, known by their mobile number. Shared across clubs.
 */
#[Fillable(['uid', 'phone', 'name', 'blocked_at', 'no_shows', 'messages_stopped_at', 'whatsapp_user_id'])]
class Customer extends Model
{
    use RecordsSync;

    /** Stored when a number was taken without a name. */
    public const UNNAMED = 'Customer';

    protected static function booted(): void
    {
        static::creating(fn (Customer $customer) => $customer->uid ??= strtolower((string) Str::ulid()));
    }

    /** The name, or the number when no name is known. */
    public function displayName(): string
    {
        return $this->name === self::UNNAMED && $this->phone ? IndianMobile::display($this->phone) : $this->name;
    }

    protected function casts(): array
    {
        return ['blocked_at' => 'immutable_datetime', 'no_shows' => 'integer'];
    }

    /** @return HasMany<Bill, $this> */
    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    /** @return HasMany<CreditEntry, $this> */
    public function creditEntries(): HasMany
    {
        return $this->hasMany(CreditEntry::class);
    }

    /** @return HasMany<CreditAccount, $this> */
    public function creditAccounts(): HasMany
    {
        return $this->hasMany(CreditAccount::class);
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** Whether they are a member at this club, or at any. */
    public function isMember(?int $clubId = null): bool
    {
        return $this->phone !== null && $this->memberships
            ->contains(fn (Membership $m) => $m->ended_at === null && ($clubId === null || $m->club_id === $clubId));
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
