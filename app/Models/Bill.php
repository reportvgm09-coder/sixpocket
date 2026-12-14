<?php

namespace App\Models;

use App\Billing\Discount;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'club_id', 'customer_name', 'buyer_gstin', 'buyer_name', 'status',
    'discount_type', 'discount_value', 'discount_reason',
    'subtotal_paise', 'discount_paise', 'round_off_paise', 'total_paise',
    'invoice_number', 'financial_year', 'opened_by', 'closed_by', 'paid_at',
])]
class Bill extends Model
{
    public const OPEN = 'open';

    public const PAID = 'paid';

    protected static function booted(): void
    {
        static::creating(fn (Bill $bill) => $bill->access_token ??= Str::random(40));
    }

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'discount_value' => 'integer',
            'subtotal_paise' => 'integer', 'discount_paise' => 'integer',
            'round_off_paise' => 'integer', 'total_paise' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function discount(): ?Discount
    {
        return Discount::from($this->discount_type, $this->discount_value);
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    /** @return HasMany<BillLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BillLine::class)->orderBy('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<PlaySession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(PlaySession::class);
    }
}
