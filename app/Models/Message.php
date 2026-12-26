<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A WhatsApp message about a booking: what it told the customer and what
 * became of it. Kept on the website only.
 */
#[Fillable(['club_id', 'booking_id', 'kind', 'station_id', 'starts_at', 'status', 'wa_id', 'reason', 'sent_at'])]
class Message extends Model
{
    use HasUlids;

    public const BOOKED = 'booked';

    public const REMINDER = 'reminder';

    public const CHANGED = 'changed';

    public const CANCELLED = 'cancelled';

    public const TEST = 'test';

    /** The kinds the owner can switch on, in the order they are sent. */
    public const KINDS = [self::BOOKED, self::REMINDER, self::CHANGED, self::CANCELLED];

    /** On its way; nobody else may send it. */
    public const SENDING = 'sending';

    /** It didn't go, and will be tried again. */
    public const RETRY = 'retry';

    public const SENT = 'sent';

    public const DELIVERED = 'delivered';

    public const READ = 'read';

    public const FAILED = 'failed';

    /** Not sent because the owner has this kind switched off. */
    public const SKIPPED = 'skipped';

    protected static function booted(): void
    {
        static::creating(fn (Message $message) => $message->club_id ??= $message->booking->club_id);
    }

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
