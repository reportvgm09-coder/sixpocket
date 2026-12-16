<?php

namespace App\Hub;

use App\Models\Hub;
use App\Models\SyncChange;
use App\Sync\SyncRow;
use App\Sync\SyncTables;
use Illuminate\Support\Facades\DB;

/**
 * What changed on the website for the PC's club since its cursor, each row
 * as it is now. A small overlap behind the cursor is read again, so a change
 * that committed late is never missed.
 */
final class ChangesSince
{
    /** The most change-log entries read per check-in; the rest come next time. */
    public const LIMIT = 500;

    /**
     * @return array{changes: list<array{seq: int, table: string, op: string, row_id: string, row: ?array}>, cursor: int}
     */
    public static function for(Hub $hub, int $cursor): array
    {
        $entries = SyncChange::where('club_id', $hub->club_id)
            ->where('id', '>', max(0, $cursor - (int) config('sixpocket.hub.pull_overlap')))
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();

        $changes = [];
        $seen = [];
        foreach ($entries as $entry) {
            $key = $entry->table_name.':'.$entry->row_id;
            if (isset($seen[$key]) || ! SyncTables::travels($entry->table_name)) {
                continue;
            }
            $seen[$key] = true;

            // Each row once, at its first place in the log (so a new station
            // still comes before the bookings on it), as it is now.
            $row = DB::table($entry->table_name)->where('id', $entry->row_id)->first();
            $changes[] = [
                'seq' => (int) $entry->id,
                'table' => $entry->table_name,
                'op' => $row ? 'upsert' : 'delete',
                'row_id' => $entry->row_id,
                'row' => $row ? SyncRow::snapshot($entry->table_name, (array) $row) : null,
            ];
        }

        return ['changes' => $changes, 'cursor' => max($cursor, (int) $entries->max('id'))];
    }
}
