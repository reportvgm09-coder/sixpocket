<?php

namespace App\Models;

use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Time on a station, from Start to Stop. Charged on its bill.
 */
#[Fillable(['club_id', 'station_id', 'bill_id', 'booking_id', 'customer_name', 'started_at', 'expected_end_at', 'ended_at', 'started_by', 'ended_by'])]
class PlaySession extends Model
{
    use HasUlids, RecordsSync;

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'expected_end_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    public function isRunning(): bool
    {
        return $this->ended_at === null;
    }

    /** @return BelongsTo<Station, $this> */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return HasMany<SessionSegment, $this> */
    public function segments(): HasMany
    {
        return $this->hasMany(SessionSegment::class)->orderBy('started_at')->orderBy('id');
    }

    public function currentSegment(): SessionSegment
    {
        return $this->segments()->whereNull('ended_at')->firstOrFail();
    }
}
