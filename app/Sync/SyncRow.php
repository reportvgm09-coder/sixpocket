<?php

namespace App\Sync;

use App\Support\Mode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One row as it travels between the club PC and the website: taken as a
 * snapshot of its raw columns on one side, and applied on the other with the
 * query builder, so applying never records a change of its own.
 */
final class SyncRow
{
    /** @var array<string, list<string>> columns per connection and table */
    private static array $columns = [];

    /**
     * The row's raw database columns, minus those that never travel. A booking
     * carries its customer by phone instead of by id.
     *
     * @param  Model|array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function snapshot(string $table, Model|array $row): array
    {
        if ($row instanceof Model) {
            $stored = DB::table($table)->where($row->getKeyName(), $row->getKey())->first();
            $row = $stored ? (array) $stored : $row->getAttributes();
        }

        $row = array_diff_key($row, array_flip(SyncTables::OMIT[$table] ?? []));

        if ($table === 'bookings') {
            $row['customer'] = self::customerFor($row['customer_id'] ?? null);
            unset($row['customer_id']);
        }

        return $row;
    }

    /**
     * Write a row that came from the other side and return it as stored.
     *
     * @param  array<string, mixed>  $row
     * @param  bool  $fromHub  true when the PC sent it (applied on the website)
     * @return array<string, mixed>
     */
    public static function apply(string $table, array $row, bool $fromHub): array
    {
        $row = array_diff_key($row, array_flip(SyncTables::OMIT[$table] ?? []));

        return match ($table) {
            'bookings' => self::applyBooking($row, $fromHub),
            'invoice_counters' => self::applyInvoiceCounter($row),
            'users' => self::applyUser($row),
            default => self::upsert($table, $row),
        };
    }

    /**
     * Remove a row the other side deleted. Removing one already gone is fine.
     */
    public static function delete(string $table, string|int $id): void
    {
        DB::table($table)->where('id', $id)->delete();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function applyBooking(array $row, bool $fromHub): array
    {
        $customer = $row['customer'] ?? null;
        unset($row['customer']);

        $local = DB::table('bookings')->where('id', $row['id'])->first();
        $local = $local ? (array) $local : null;

        $row['customer_id'] = self::findOrCreateCustomer($customer, $local['customer_id'] ?? null, $fromHub);
        $merged = BookingMerge::merge($local, $row, $fromHub);

        if (! $fromHub) {
            $merged = self::withoutMissingLinks($merged);
        }

        return self::upsert('bookings', $merged);
    }

    /**
     * The PC holds only its own play sessions and the club's current staff.
     * A booking from the website may point at a session played before the PC
     * was paired, or at someone who has left: the PC keeps the booking and
     * drops the link it can't hold.
     *
     * @param  array<string, mixed>  $booking
     * @return array<string, mixed>
     */
    private static function withoutMissingLinks(array $booking): array
    {
        foreach (['play_session_id' => 'play_sessions', 'cancelled_by' => 'users', 'created_by' => 'users'] as $column => $table) {
            if (($booking[$column] ?? null) !== null && ! DB::table($table)->where('id', $booking[$column])->exists()) {
                $booking[$column] = null;
            }
        }

        return $booking;
    }

    /**
     * Invoice numbers only go up: the higher count wins, matched by club and
     * financial year rather than by id.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function applyInvoiceCounter(array $row): array
    {
        $match = ['club_id' => $row['club_id'], 'financial_year' => $row['financial_year']];
        $local = DB::table('invoice_counters')->where($match)->first();

        if ($local === null) {
            DB::table('invoice_counters')->insert($match + [
                'prefix' => $row['prefix'] ?? null,
                'last_number' => (int) $row['last_number'],
                'created_at' => $row['created_at'] ?? now(),
                'updated_at' => $row['updated_at'] ?? now(),
            ]);
        } elseif ((int) $row['last_number'] > (int) $local->last_number) {
            DB::table('invoice_counters')->where('id', $local->id)->update([
                'last_number' => (int) $row['last_number'],
                'updated_at' => $row['updated_at'] ?? now(),
            ]);
        }

        return (array) DB::table('invoice_counters')->where($match)->first();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    /**
     * A login the owner signed out everywhere: its "keep me signed in"
     * devices on this side stop working too (remember tokens never travel).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function applyUser(array $row): array
    {
        $before = DB::table('users')->where('id', $row['id'])->value('signed_out_at');
        $applied = self::upsert('users', $row);

        if (($applied['signed_out_at'] ?? null) !== null && $applied['signed_out_at'] !== $before) {
            DB::table('users')->where('id', $row['id'])->update(['remember_token' => Str::random(60)]);
        }

        return $applied;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function upsert(string $table, array $row): array
    {
        $row = array_intersect_key($row, array_flip(self::columns($table)));
        $query = DB::table($table)->where('id', $row['id']);

        // Update or insert by id only. MySQL's upsert would update whichever
        // row matched any unique column, such as another booking's code.
        if ($query->exists()) {
            $query->update(array_diff_key($row, ['id' => true]));
        } else {
            DB::table($table)->insert($row);
        }

        return (array) DB::table($table)->where('id', $row['id'])->first();
    }

    /**
     * @return array{phone: ?string, name: ?string, blocked_at: ?string, no_shows: int}|null
     */
    private static function customerFor(?int $customerId): ?array
    {
        $customer = $customerId ? DB::table('customers')->where('id', $customerId)->first() : null;
        if (! $customer) {
            return null;
        }

        // Only the website holds every booking, so only it can count no-shows.
        $noShows = Mode::isCloud()
            ? DB::table('bookings')->where('customer_id', $customer->id)->where('status', 'no_show')->count()
            : (int) $customer->no_shows;

        return [
            'phone' => $customer->phone,
            'name' => $customer->name,
            'blocked_at' => $customer->blocked_at,
            'no_shows' => $noShows,
        ];
    }

    /**
     * Customers are known by phone on both sides; their ids differ. The
     * website owns blocking a number and the no-show count, so a booking from
     * the PC only brings the customer's name.
     *
     * @param  array<string, mixed>|null  $customer
     */
    private static function findOrCreateCustomer(?array $customer, ?int $localCustomerId, bool $fromHub): int
    {
        $phone = $customer['phone'] ?? null;
        $existing = $phone !== null
            ? DB::table('customers')->where('phone', $phone)->first()
            : ($localCustomerId ? DB::table('customers')->where('id', $localCustomerId)->first() : null);

        $values = array_filter(['name' => $customer['name'] ?? null], fn ($value) => filled($value));
        if (! $fromHub) {
            $values += ['blocked_at' => $customer['blocked_at'] ?? null, 'no_shows' => (int) ($customer['no_shows'] ?? 0)];
        }

        if ($existing) {
            if ($values !== []) {
                DB::table('customers')->where('id', $existing->id)->update($values + ['updated_at' => now()]);
            }

            return (int) $existing->id;
        }

        return (int) DB::table('customers')->insertGetId(
            ['phone' => $phone, 'name' => $values['name'] ?? 'Customer'] + $values + ['created_at' => now(), 'updated_at' => now()],
        );
    }

    /**
     * @return list<string>
     */
    private static function columns(string $table): array
    {
        $key = DB::getDefaultConnection().'.'.$table;

        return self::$columns[$key] ??= Schema::getColumnListing($table);
    }
}
