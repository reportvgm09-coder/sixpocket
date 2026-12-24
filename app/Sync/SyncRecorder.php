<?php

namespace App\Sync;

use App\Models\Club;
use App\Models\Hub;
use App\Models\OutboxEntry;
use App\Models\SyncChange;
use App\Models\User;
use App\Support\Mode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Notes what changed so the other side can fetch it.
 *
 * - On the club PC, rows it sends up go into the outbox with a snapshot.
 * - On the website, bookings and reference data go into the change log of
 *   each affected club that has a PC.
 *
 * Rows applied from the other side are written with the query builder and
 * never pass through here.
 */
final class SyncRecorder
{
    public static function saved(Model $model): void
    {
        if (! self::changedSomethingThatTravels($model)) {
            return;
        }

        self::record($model, 'upsert');
    }

    /**
     * Send a row again although this side didn't change it: a merged booking
     * that came out different from what the other side has.
     */
    public static function resend(Model $model): void
    {
        self::record($model, 'upsert');
    }

    public static function deleted(Model $model): void
    {
        self::record($model, 'delete');
    }

    /**
     * The PC took the next invoice number; the counter is written with the
     * query builder, so it is recorded by hand.
     */
    public static function invoiceCounter(int $clubId, string $financialYear): void
    {
        if (! Mode::isHub()) {
            return;
        }

        $row = DB::table('invoice_counters')->where('club_id', $clubId)->where('financial_year', $financialYear)->first();
        if ($row) {
            self::outbox('invoice_counters', (string) $row->id, 'upsert', SyncRow::snapshot('invoice_counters', (array) $row));
        }
    }

    /**
     * Log a change by hand on the website, such as a merged booking that
     * came out different from what the PC sent.
     */
    public static function changed(string $table, string $id, int $clubId): void
    {
        if (Mode::isCloud()) {
            SyncChange::create(['club_id' => $clubId, 'table_name' => $table, 'row_id' => $id, 'op' => 'upsert', 'created_at' => now()]);
        }
    }

    /**
     * A login joined a club or changed role there. The role is kept on the
     * club_user row, which Eloquent writes without a model, so the login and
     * that row are logged by hand for the club's PC.
     */
    public static function membership(User $user, Club $club): void
    {
        if (! Mode::isCloud() || ! Hub::where('club_id', $club->id)->whereNull('revoked_at')->exists()) {
            return;
        }

        $membership = DB::table('club_user')->where('club_id', $club->id)->where('user_id', $user->id)->value('id');

        foreach (['users' => $user->id, 'club_user' => $membership] as $table => $id) {
            if ($id !== null) {
                SyncChange::create(['club_id' => $club->id, 'table_name' => $table, 'row_id' => (string) $id, 'op' => 'upsert', 'created_at' => now()]);
            }
        }
    }

    private static function record(Model $model, string $op): void
    {
        $table = $model->getTable();
        $id = (string) $model->getKey();

        if (Mode::isHub()) {
            if (in_array($table, SyncTables::UP, true)) {
                self::outbox($table, $id, $op, $op === 'delete' ? null : SyncRow::snapshot($table, $model));
            }

            return;
        }

        if (! in_array($table, SyncTables::BOTH, true) && ! in_array($table, SyncTables::DOWN, true)) {
            return;
        }

        foreach (self::clubsWithAPc($model) as $clubId) {
            SyncChange::create(['club_id' => $clubId, 'table_name' => $table, 'row_id' => $id, 'op' => $op, 'created_at' => now()]);
        }
    }

    private static function outbox(string $table, string $id, string $op, ?array $row): void
    {
        OutboxEntry::create(['table_name' => $table, 'row_id' => $id, 'op' => $op, 'row' => $row, 'created_at' => now()]);
    }

    /**
     * @return list<int>
     */
    private static function clubsWithAPc(Model $model): array
    {
        // A customer is shared between clubs, so every paired PC hears.
        if ($model->getTable() === 'customers') {
            return Hub::whereNull('revoked_at')->distinct()->orderBy('club_id')->pluck('club_id')->map(fn ($id) => (int) $id)->all();
        }

        $clubIds = match ($model->getTable()) {
            'clubs' => [$model->getKey()],
            'users' => DB::table('club_user')->where('user_id', $model->getKey())->pluck('club_id')->all(),
            default => [$model->getAttribute('club_id')],
        };

        $clubIds = array_values(array_filter($clubIds));

        return $clubIds === [] ? [] : Hub::whereIn('club_id', $clubIds)->whereNull('revoked_at')
            ->distinct()->orderBy('club_id')->pluck('club_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * A save that changed nothing, or only columns that never travel (and
     * the timestamp they bump), has nothing to send.
     */
    private static function changedSomethingThatTravels(Model $model): bool
    {
        if ($model->getRawOriginal() === []) {
            return true; // just inserted
        }

        $ignored = array_merge(SyncTables::OMIT[$model->getTable()] ?? [], [$model->getUpdatedAtColumn()]);

        return array_diff(array_keys($model->getDirty()), $ignored) !== [];
    }
}
