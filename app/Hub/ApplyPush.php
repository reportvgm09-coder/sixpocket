<?php

namespace App\Hub;

use App\Booking\BookingCode;
use App\Members\SignInMember;
use App\Models\CreditEntry;
use App\Models\Expense;
use App\Models\Hub;
use App\Models\MemberLogin;
use App\Models\Membership;
use App\Sync\BookingMerge;
use App\Sync\SyncRecorder;
use App\Sync\SyncRow;
use App\Sync\SyncTables;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores a batch of the PC's outbox on the website: all of it or none of it,
 * in order. Every row is checked against the PC's own club first.
 */
final class ApplyPush
{
    /** Only these rows are ever deleted on the PC: an empty café bill, a removed line, a changed player, an undone paid-out or repayment. */
    private const DELETABLE = ['bills', 'bill_lines', 'session_players', 'expenses', 'credit_entries'];

    /** Columns that point at another row, and the table holding its club. */
    private const PARENTS = [
        'station_id' => 'stations',
        'bill_id' => 'bills',
        'split_from_id' => 'bills',
        'play_session_id' => 'play_sessions',
        'booking_id' => 'bookings',
        'menu_item_id' => 'menu_items',
        'tax_category_id' => 'tax_categories',
        'expense_category_id' => 'expense_categories',
    ];

    /** Columns that name a staff login. */
    private const USERS = ['opened_by', 'closed_by', 'started_by', 'ended_by', 'user_id', 'cancelled_by', 'created_by', 'recorded_by', 'counted_by', 'added_by', 'ended_by'];

    /**
     * @param  list<array{id: int, table_name: string, row_id: string, op: string, row: ?array}>  $entries
     * @return array{applied_up_to: ?int, recoded: list<array{id: string, code: string}>}
     */
    public function handle(Hub $hub, array $entries): array
    {
        return DB::transaction(function () use ($hub, $entries) {
            $appliedUpTo = null;
            $recoded = [];

            foreach ($entries as $entry) {
                $id = (int) $entry['id'];
                $table = (string) $entry['table_name'];

                if (! in_array($table, SyncTables::UP, true)) {
                    throw new RefusedRow($id, "The PC can't send {$table} rows.");
                }

                try {
                    if ($entry['op'] === 'delete') {
                        $this->delete($hub, $id, $table, (string) $entry['row_id']);
                    } else {
                        $row = (array) ($entry['row'] ?? []);
                        if (($row['id'] ?? null) === null || (string) $row['id'] !== (string) $entry['row_id']) {
                            throw new RefusedRow($id, "The {$table} row has no id or the wrong one.");
                        }
                        $this->checkOwnership($hub, $id, $table, $row);
                        // The PC numbers its customers itself: its ids mean nothing here.
                        $stored = $table === 'customers' ? null : DB::table($table)->where('id', $row['id'])->first();
                        if ($stored) {
                            $this->checkOwnership($hub, $id, $table, (array) $stored);
                        }
                        if ($table === 'expenses' && (($row['source'] ?? null) !== Expense::COUNTER || ($stored && $stored->source !== Expense::COUNTER))) {
                            throw new RefusedRow($id, 'The PC can only send paid-outs recorded at the counter.');
                        }

                        if ($table === 'credit_entries' && (($row['source'] ?? null) !== CreditEntry::COUNTER || ($stored && $stored->source !== CreditEntry::COUNTER))) {
                            throw new RefusedRow($id, 'The PC can only send entries made at the counter.');
                        }
                        if ($table === 'memberships') {
                            // The PC only adds plain members and gives new login codes; what else the website has stands.
                            if (! $stored) {
                                SyncRow::apply($table, ['type' => Membership::MEMBER, 'credit' => false, 'ended_at' => null, 'ended_by' => null] + $row, true);
                            } else {
                                $this->applyLoginCode($stored, $row);
                            }
                        } elseif ($table === 'customers') {
                            $this->applyCustomer($hub, $row);
                        } elseif ($table === 'bookings') {
                            $recoded = $this->applyBooking($hub, $row, $stored ? (array) $stored : null) + $recoded;
                        } else {
                            SyncRow::apply($table, $row, true);
                        }
                    }
                } catch (QueryException $e) {
                    throw new RefusedRow($id, "Couldn't store the {$table} row: ".Str::limit($e->getPrevious()?->getMessage() ?? $e->getMessage(), 160));
                }

                $appliedUpTo = $id;
            }

            return ['applied_up_to' => $appliedUpTo, 'recoded' => array_values($recoded)];
        });
    }

    /**
     * A login code staff gave on the PC replaces an older one, here too:
     * the member is signed out everywhere and may try again at once.
     *
     * @param  array<string, mixed>  $row
     */
    private function applyLoginCode(object $stored, array $row): void
    {
        $made = $row['code_made_at'] ?? null;
        if (empty($row['code_hash']) || ! is_string($made) || ($stored->code_made_at !== null && $made <= $stored->code_made_at)) {
            return;
        }

        DB::table('memberships')->where('id', $stored->id)->update(['code_hash' => $row['code_hash'], 'code_made_at' => $made]);
        MemberLogin::where('membership_id', $stored->id)->delete();
        if ($phone = DB::table('customers')->where('id', $stored->customer_id)->value('phone')) {
            SignInMember::forgetTries($phone);
        }
    }

    /**
     * An offline booking may arrive with a code another booking already has:
     * it gets a fresh one, which goes back to the PC.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $stored
     * @return array<string, array{id: string, code: string}>
     */
    private function applyBooking(Hub $hub, array $row, ?array $stored): array
    {
        $recoded = [];
        $newCode = false;

        if ($stored !== null) {
            // Already here: the code it has stays (the merge keeps it). If the
            // PC hasn't taken it yet, say so again.
            if ($stored['code'] !== ($row['code'] ?? null)) {
                $recoded[$row['id']] = ['id' => (string) $row['id'], 'code' => $stored['code']];
            }
        } elseif (DB::table('bookings')->where('code', $row['code'] ?? '')->exists()) {
            $row['code'] = $this->freshCode();
            $recoded[$row['id']] = ['id' => (string) $row['id'], 'code' => $row['code']];
            $newCode = true;
        }

        $result = SyncRow::apply('bookings', $row, true);

        if ($newCode || BookingMerge::differs($result, $row)) {
            SyncRecorder::changed('bookings', (string) $row['id'], $hub->club_id);
        }

        return $recoded;
    }

    /**
     * The website's record wins; where it differs, the PC is told.
     *
     * @param  array<string, mixed>  $row
     */
    private function applyCustomer(Hub $hub, array $row): void
    {
        $stored = SyncRow::apply('customers', $row, true);

        if (($stored['uid'] ?? null) !== ($row['uid'] ?? null)
            || $stored['name'] !== ($row['name'] ?? null)
            || $stored['phone'] !== ($row['phone'] ?? null)
            || $stored['blocked_at'] !== ($row['blocked_at'] ?? null)) {
            SyncRecorder::changed('customers', (string) $stored['id'], $hub->club_id);
        }
    }

    private function delete(Hub $hub, int $entryId, string $table, string $rowId): void
    {
        if (! in_array($table, self::DELETABLE, true)) {
            throw new RefusedRow($entryId, "The PC can't delete {$table} rows.");
        }

        $stored = DB::table($table)->where('id', $rowId)->first();
        if ($stored) {
            $this->checkOwnership($hub, $entryId, $table, (array) $stored);
            if ($table === 'expenses' && $stored->source !== Expense::COUNTER) {
                throw new RefusedRow($entryId, 'The PC can’t delete an expense recorded in the owner pages.');
            }
            if ($table === 'credit_entries' && $stored->source !== CreditEntry::COUNTER) {
                throw new RefusedRow($entryId, 'The PC can only remove entries made at the counter.');
            }
            SyncRow::delete($table, $rowId);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function checkOwnership(Hub $hub, int $entryId, string $table, array $row): void
    {
        if (array_key_exists('club_id', $row) && (int) $row['club_id'] !== $hub->club_id) {
            throw new RefusedRow($entryId, "The {$table} row belongs to another club.");
        }

        foreach (self::PARENTS as $column => $parentTable) {
            if (($row[$column] ?? null) === null) {
                continue;
            }
            $club = DB::table($parentTable)->where('id', $row[$column])->value('club_id');
            if ($club !== null && (int) $club !== $hub->club_id) {
                throw new RefusedRow($entryId, "The {$table} row points at another club's {$parentTable}.");
            }
        }

        if (($row['session_segment_id'] ?? null) !== null) {
            $club = DB::table('session_segments')->join('play_sessions', 'play_sessions.id', '=', 'session_segments.play_session_id')
                ->where('session_segments.id', $row['session_segment_id'])->value('play_sessions.club_id');
            if ($club !== null && (int) $club !== $hub->club_id) {
                throw new RefusedRow($entryId, "The {$table} row points at another club's play time.");
            }
        }

        foreach (self::USERS as $column) {
            if (($row[$column] ?? null) === null) {
                continue;
            }
            if (! DB::table('club_user')->where('club_id', $hub->club_id)->where('user_id', $row[$column])->exists()) {
                throw new RefusedRow($entryId, "The {$table} row names a login that isn't this club's.");
            }
        }
    }

    private function freshCode(): string
    {
        do {
            $code = BookingCode::generate();
        } while (DB::table('bookings')->where('code', $code)->exists());

        return $code;
    }
}
