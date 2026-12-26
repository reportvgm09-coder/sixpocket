<?php

namespace App\Hub;

use App\Models\Booking;
use App\Models\OutboxEntry;
use App\Sync\BookingMerge;
use App\Sync\SyncRecorder;
use App\Sync\SyncRow;
use App\Sync\SyncTables;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The safety net: at startup and every 10 minutes the PC fetches everything
 * it keeps and replaces what it holds. Its own unsent work is never lost.
 */
final class FullRefresh
{
    public function __construct(private HubTransport $transport) {}

    public function run(CarbonInterface $now): void
    {
        $snapshot = $this->transport->send('GET', 'api/hub/snapshot');

        DB::transaction(function () use ($snapshot, $now) {
            foreach ($snapshot['tables']['customers'] ?? [] as $row) {
                SyncRow::apply('customers', $row, false);
            }
            $this->replaceReferenceData($snapshot['tables']);
            $this->mergeBookings($snapshot['tables']['bookings'] ?? [], $snapshot['window'] ?? null);

            // Added to, never replaced. One this PC has changed and not yet
            // sent (a repayment just undone) is left as it is here.
            foreach (['credit_entries', 'memberships'] as $table) {
                $unsent = OutboxEntry::where('table_name', $table)->pluck('row_id')->flip();
                foreach ($snapshot['tables'][$table] ?? [] as $row) {
                    if (! $unsent->has($row['id'])) {
                        SyncRow::apply($table, $row, false);
                    }
                }
            }
            foreach ($snapshot['tables']['invoice_counters'] ?? [] as $row) {
                SyncRow::apply('invoice_counters', $row, false);
            }

            $state = HubState::load();
            $state->cursor = (int) $snapshot['cursor'];
            $state->refreshedAt = $now->toImmutable();
            $state->lastContactAt = $now->toImmutable();
            $state->save();
        });
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $tables
     */
    private function replaceReferenceData(array $tables): void
    {
        foreach (SyncTables::DOWN as $table) {
            foreach ($tables[$table] ?? [] as $row) {
                SyncRow::apply($table, $row, false);
            }
        }

        // Children before parents. A row the website deleted that a kept
        // floor record still points to (a station with old games on it) stays.
        foreach (array_reverse(SyncTables::DOWN) as $table) {
            $keep = array_column($tables[$table] ?? [], 'id');
            foreach (DB::table($table)->whereNotIn('id', $keep)->pluck('id') as $id) {
                try {
                    DB::table($table)->where('id', $id)->delete();
                } catch (QueryException) {
                    // still referenced: keep it
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $bookings
     * @param  array{from: string, until: string}|null  $window
     */
    private function mergeBookings(array $bookings, ?array $window): void
    {
        foreach ($bookings as $row) {
            $stored = SyncRow::apply('bookings', $row, false);
            if (BookingMerge::differs($stored, $row)) {
                SyncRecorder::resend(Booking::findOrFail($row['id']));
            }
        }

        if ($window === null) {
            return;
        }

        // A booking the website no longer has is dropped, unless it is still
        // waiting to be sent or one of the PC's own games belongs to it.
        DB::table('bookings')
            ->where('starts_at', '>=', $window['from'])->where('starts_at', '<', $window['until'])
            ->whereNotIn('id', array_column($bookings, 'id'))
            ->whereNotIn('id', OutboxEntry::where('table_name', 'bookings')->select('row_id'))
            ->whereNotIn('id', DB::table('play_sessions')->whereNotNull('booking_id')->select('booking_id'))
            ->delete();
    }
}
