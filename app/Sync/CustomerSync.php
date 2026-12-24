<?php

namespace App\Sync;

use App\Models\Customer;
use App\Support\Mode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds or makes this side's row for a customer who came from the other side.
 * Local ids differ, so customers are matched by their travelling id and then
 * by phone. The website owns the travelling id, blocking a number and the
 * no-show count.
 */
final class CustomerSync
{
    /** The name left behind when someone's details are deleted. */
    public const REMOVED = 'Removed';

    /**
     * @param  array{uid?: ?string, phone?: ?string, name?: ?string, blocked_at?: ?string, no_shows?: int}|null  $customer
     * @param  ?int  $localId  the customer the row already points at here
     * @param  bool  $fromHub  true on the website, taking what the PC sent
     */
    public static function resolve(?array $customer, ?int $localId, bool $fromHub): ?int
    {
        if ($customer === null) {
            return null;
        }

        $uid = $customer['uid'] ?? null;
        $phone = $customer['phone'] ?? null;
        $name = $customer['name'] ?? null;

        $existing = ($uid !== null ? DB::table('customers')->where('uid', $uid)->first() : null)
            ?? ($phone !== null ? DB::table('customers')->where('phone', $phone)->first() : null)
            ?? ($phone === null && $localId ? DB::table('customers')->where('id', $localId)->first() : null);

        if (! $existing) {
            return (int) DB::table('customers')->insertGetId([
                'uid' => $uid ?? strtolower((string) Str::ulid()),
                'phone' => $phone,
                'name' => filled($name) ? $name : Customer::UNNAMED,
                'blocked_at' => $fromHub ? null : ($customer['blocked_at'] ?? null),
                'no_shows' => $fromHub ? 0 : (int) ($customer['no_shows'] ?? 0),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // A PC that still holds someone's old details mustn't put them back.
        if ($fromHub && $existing->phone === null && $existing->name === self::REMOVED) {
            return (int) $existing->id;
        }

        $values = [];
        if (filled($name) && ($name !== Customer::UNNAMED || $existing->name === Customer::UNNAMED)) {
            $values['name'] = $name;
        }

        $phoneIsFree = fn () => ! DB::table('customers')->where('phone', $phone)->where('id', '!=', $existing->id)->exists();

        if ($fromHub) {
            if ($existing->phone === null && $phone !== null && $phoneIsFree()) {
                $values['phone'] = $phone;
            }
        } else {
            $values['blocked_at'] = $customer['blocked_at'] ?? null;
            $values['no_shows'] = (int) ($customer['no_shows'] ?? 0);
            if (array_key_exists('phone', $customer) && ($phone === null || $phoneIsFree())) {
                $values['phone'] = $phone;
            }
            if ($uid !== null && ! DB::table('customers')->where('uid', $uid)->where('id', '!=', $existing->id)->exists()) {
                $values['uid'] = $uid;
            }
        }

        if ($values !== []) {
            DB::table('customers')->where('id', $existing->id)->update($values + ['updated_at' => now()]);
        }

        return (int) $existing->id;
    }

    /**
     * A customer as they travel, by their local id.
     *
     * @return array{uid: string, phone: ?string, name: string, blocked_at: ?string, no_shows: int}|null
     */
    public static function payload(?int $customerId): ?array
    {
        $customer = $customerId ? DB::table('customers')->where('id', $customerId)->first() : null;
        if (! $customer) {
            return null;
        }

        return [
            'uid' => $customer->uid,
            'phone' => $customer->phone,
            'name' => $customer->name,
            'blocked_at' => $customer->blocked_at,
            'no_shows' => self::noShows($customer),
        ];
    }

    /** Only the website holds every booking, so only it can count no-shows. */
    public static function noShows(object $customer): int
    {
        return Mode::isCloud()
            ? DB::table('bookings')->where('customer_id', $customer->id)->where('status', 'no_show')->count()
            : (int) $customer->no_shows;
    }
}
