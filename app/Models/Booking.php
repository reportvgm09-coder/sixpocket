<?php

namespace App\Models;

use App\Enums\PlayerMode;
use App\Support\PublicUrl;
use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A claim on a station for a time range, made online or by staff for a
 * caller. It blocks the station until it is checked in, cancelled, or its
 * start plus the grace period passes with nobody arriving.
 */
#[Fillable([
    'club_id', 'station_id', 'customer_id', 'guest_name', 'whatsapp', 'code', 'access_token', 'source', 'mode',
    'starts_at', 'ends_at', 'quoted_paise', 'status', 'checked_in_at', 'cancelled_at',
    'cancel_reason', 'cancelled_by', 'play_session_id', 'created_by', 'created_ip', 'request_token',
    'made_offline',
])]
class Booking extends Model
{
    use HasUlids, RecordsSync;

    public const BOOKED = 'booked';

    public const CHECKED_IN = 'checked_in';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const NO_SHOW = 'no_show';

    public const ONLINE = 'online';

    public const PHONE = 'phone';

    protected static function booted(): void
    {
        static::creating(fn (Booking $booking) => $booking->access_token ??= Str::random(40));
    }

    protected function casts(): array
    {
        return [
            'mode' => PlayerMode::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'checked_in_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'quoted_paise' => 'integer',
            'made_offline' => 'boolean',
            'whatsapp' => 'boolean',
        ];
    }

    /** Who the counter calls out: the name typed for this booking, else who the number belongs to. */
    public function customerName(): string
    {
        return $this->guest_name ?? $this->customer?->displayName() ?? Customer::UNNAMED;
    }

    /** Whether the owner has this message on for this booking, and its customer takes messages. */
    public function willHear(string $kind): bool
    {
        $since = $this->club->{"wa_{$kind}_since"};

        return $since !== null && $this->created_at->greaterThanOrEqualTo($since) && $this->starts_at->isFuture()
            && $this->whatsapp && $this->customer?->phone !== null && $this->customer->messages_stopped_at === null;
    }

    public function minutes(): int
    {
        return (int) round($this->starts_at->diffInMinutes($this->ends_at));
    }

    /**
     * The customer's own page for this booking. It needs the token, so the
     * short code alone can't open someone else's booking.
     */
    public function url(): string
    {
        return PublicUrl::to(route('booking.show', ['code' => $this->code, 'k' => $this->access_token], absolute: false));
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return BelongsTo<Station, $this> */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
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

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
