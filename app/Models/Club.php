<?php

namespace App\Models;

use App\Hub\HubState;
use App\Support\Mode;
use App\Sync\RecordsSync;
use Database\Factories\ClubFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['name', 'slug', 'legal_name', 'gstin', 'address', 'state', 'state_code', 'invoice_prefix', 'phone', 'whatsapp', 'maps_url',
    'window_days', 'staff_window_days', 'durations', 'min_minutes', 'max_upcoming_per_phone', 'grace_minutes', 'walkin_hold_minutes', 'billing_minimum_minutes', 'credit_limit_paise',
    'wa_booked_since', 'wa_reminder_since', 'wa_changed_since', 'wa_cancelled_since'])]
class Club extends Model
{
    /** @use HasFactory<ClubFactory> */
    use HasFactory, RecordsSync;

    protected function casts(): array
    {
        return array_fill_keys(['wa_booked_since', 'wa_reminder_since', 'wa_changed_since', 'wa_cancelled_since'], 'immutable_datetime');
    }

    /**
     * The club this site serves (config: sixpocket.club).
     */
    public static function current(): self
    {
        // The club PC serves the club it was paired with.
        if (Mode::isHub() && ($id = HubState::clubId())) {
            return static::findOrFail($id);
        }

        return static::where('slug', config('sixpocket.club'))->firstOrFail();
    }

    /** Whether customers get any booking message on WhatsApp. */
    public function messagesOn(): bool
    {
        return collect(Message::KINDS)->contains(fn (string $kind) => $this->{"wa_{$kind}_since"} !== null);
    }

    /**
     * Labels of the GST details an invoice needs but the club hasn't set.
     *
     * @return list<string>
     */
    public function missingGstDetails(): array
    {
        $required = ['legal_name' => 'legal name', 'gstin' => 'GSTIN', 'address' => 'address', 'state' => 'state', 'state_code' => 'state code'];

        return array_values(array_filter($required, fn ($label, $column) => blank($this->{$column}), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * What the counter needs before it can take payment, each with whether
     * it's done: the GST details, then a rate and code per tax category.
     *
     * @return array<string, bool>
     */
    public function paymentChecklist(): array
    {
        $list = ['GST details' => $this->missingGstDetails() === []];
        foreach ($this->taxCategories()->orderBy('id')->get() as $category) {
            $list["Rate and code for {$category->name}"] = $category->isReady();
        }

        return $list;
    }

    /** @return HasMany<Station, $this> */
    public function stations(): HasMany
    {
        return $this->hasMany(Station::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasMany<MenuItem, $this> */
    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }

    /** @return HasMany<TaxCategory, $this> */
    public function taxCategories(): HasMany
    {
        return $this->hasMany(TaxCategory::class);
    }

    /**
     * The club PC that runs the counter, if one is paired.
     *
     * @return HasOne<Hub, $this>
     */
    public function hub(): HasOne
    {
        return $this->hasOne(Hub::class)->whereNull('revoked_at')->latestOfMany();
    }

    public function hasHub(): bool
    {
        return $this->hub()->exists();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }
}
