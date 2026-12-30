<?php

namespace App\Models;

use App\Billing\Discount;
use App\Support\Money;
use App\Support\PublicUrl;
use App\Sync\RecordsSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

#[Fillable([
    'club_id', 'split_from_id', 'customer_id', 'customer_name', 'buyer_gstin', 'buyer_name', 'status',
    'discount_type', 'discount_value', 'discount_reason',
    'subtotal_paise', 'discount_paise', 'round_off_paise', 'total_paise',
    'invoice_number', 'financial_year', 'opened_by', 'closed_by', 'paid_at',
    'cancelled_at', 'cancelled_by', 'cancel_reason',
])]
class Bill extends Model
{
    use HasUlids, RecordsSync;

    public const OPEN = 'open';

    public const PAID = 'paid';

    /** Paid, then cancelled by the owner: keeps its number, not in takings. */
    public const CANCELLED = 'cancelled';

    /** Shared between the players: each share is a bill of its own, this one is only the record. */
    public const SPLIT = 'split';

    protected static function booted(): void
    {
        static::creating(fn (Bill $bill) => $bill->access_token ??= Str::random(40));
    }

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'discount_value' => 'integer',
            'subtotal_paise' => 'integer', 'discount_paise' => 'integer',
            'round_off_paise' => 'integer', 'total_paise' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::CANCELLED;
    }

    public function discount(): ?Discount
    {
        return Discount::from($this->discount_type, $this->discount_value);
    }

    /**
     * The customer's link to this bill's invoice, once it is paid.
     */
    public function invoiceUrl(): string
    {
        return PublicUrl::to(route('invoice', $this->access_token, absolute: false));
    }

    /**
     * A WhatsApp share link with the invoice number, total and link.
     */
    public function whatsappUrl(): string
    {
        $text = "{$this->club->name} · Invoice {$this->invoice_number} · ".Money::format($this->total_paise).' · '.$this->invoiceUrl();

        return 'https://wa.me/?text='.rawurlencode($text);
    }

    /** @return BelongsTo<User, $this> */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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

    /** @return HasMany<Bill, $this> the payers' bills, when this one was split */
    public function shares(): HasMany
    {
        return $this->hasMany(Bill::class, 'split_from_id')->orderBy('id');
    }

    /** @return BelongsTo<Bill, $this> */
    public function splitFrom(): BelongsTo
    {
        return $this->belongsTo(Bill::class, 'split_from_id');
    }

    /**
     * Leaves out bills for a game the billed customer played in: that game
     * already counts as their visit.
     *
     * @param  Builder<Bill>  $query
     */
    public function scopeNotForOwnGame(Builder $query): void
    {
        $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('session_players as sp')
            ->join('play_sessions as ps', 'ps.id', '=', 'sp.play_session_id')
            ->whereColumn('sp.customer_id', 'bills.customer_id')
            ->where(fn ($q) => $q->whereColumn('ps.bill_id', 'bills.id')->orWhereColumn('ps.bill_id', 'bills.split_from_id')));
    }

    /** @return HasMany<PlaySession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(PlaySession::class);
    }

    /**
     * The GST in the prices, by rate, highest first: the invoice's tax table.
     *
     * @return Collection<int, array{taxable_paise: int, cgst_paise: int, sgst_paise: int}>
     */
    public function taxByRate(): Collection
    {
        return $this->lines->groupBy('tax_rate_bp')->sortKeysDesc()->map(fn ($lines) => [
            'taxable_paise' => $lines->sum('taxable_paise'),
            'cgst_paise' => $lines->sum('cgst_paise'),
            'sgst_paise' => $lines->sum('sgst_paise'),
        ]);
    }
}
