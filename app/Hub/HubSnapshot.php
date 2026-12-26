<?php

namespace App\Hub;

use App\Booking\BookingRules;
use App\Booking\OpeningHours;
use App\Models\Club;
use App\Models\SyncChange;
use App\Sync\SyncRow;
use App\Sync\SyncTables;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Everything the club PC keeps, as it is now: the club's reference data, its
 * staff, the bookings in its window and its invoice counters. Used when the
 * PC is first connected, at startup and by the 10-minute full refresh.
 */
final class HubSnapshot
{
    /**
     * @return array{server_time: string, cursor: int, window: array{from: string, until: string}, tables: array<string, list<array<string, mixed>>>}
     */
    public static function for(Club $club, CarbonInterface $now): array
    {
        // Read the cursor first: a change made while the snapshot is read is
        // then fetched again, never missed.
        $cursor = (int) SyncChange::where('club_id', $club->id)->max('id');

        $tables = [];
        foreach (SyncTables::DOWN as $table) {
            $tables[$table] = self::rows($table, self::scope($table, $club->id));
        }

        [$from, $until] = self::bookingWindow($club, $now);
        $tables['bookings'] = self::rows('bookings', DB::table('bookings')
            ->where('club_id', $club->id)->where('starts_at', '>=', $from)->where('starts_at', '<', $until));
        // Every customer and every entry: balances are never worked out from a window.
        $tables['customers'] = self::rows('customers', DB::table('customers'));
        $tables['credit_entries'] = self::rows('credit_entries', DB::table('credit_entries')->where('club_id', $club->id));
        $tables['memberships'] = self::rows('memberships', DB::table('memberships')->where('club_id', $club->id));
        $tables['invoice_counters'] = self::rows('invoice_counters', DB::table('invoice_counters')->where('club_id', $club->id));

        return [
            'server_time' => $now->format('Y-m-d H:i:s'),
            'cursor' => $cursor,
            'window' => ['from' => $from->format('Y-m-d H:i:s'), 'until' => $until->format('Y-m-d H:i:s')],
            'tables' => $tables,
        ];
    }

    /**
     * From the start of the day before today's business day to the morning
     * after the last day staff can book, so late-night starts are included.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public static function bookingWindow(Club $club, CarbonInterface $now): array
    {
        $dates = OpeningHours::bookableDates($club, $now, BookingRules::current()->staffWindowDays);

        return [$dates[0]->subDay()->startOfDay(), end($dates)->addDay()->startOfDay()->addHours(12)];
    }

    private static function scope(string $table, int $clubId): Builder
    {
        return match ($table) {
            'clubs' => DB::table('clubs')->where('id', $clubId),
            'users' => DB::table('users')->whereIn('id', DB::table('club_user')->where('club_id', $clubId)->select('user_id')),
            default => DB::table($table)->where('club_id', $clubId),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(string $table, Builder $query): array
    {
        return $query->orderBy('id')->get()->map(fn ($row) => SyncRow::snapshot($table, (array) $row))->all();
    }
}
