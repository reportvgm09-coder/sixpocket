<?php

namespace App\Console\Commands;

use App\Booking\OpeningHours;
use App\Models\Bill;
use App\Models\Club;
use App\Support\Mode;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the club PC's database small. The website keeps everything, so the
 * PC drops its own floor records once they are sent and older than 90 days,
 * and bookings it no longer needs. Nothing here is sent as a deletion.
 */
class HubPruneCommand extends Command
{
    protected $signature = 'sixpocket:hub-prune';

    protected $description = 'Remove old, already sent records from the club PC';

    public function handle(): int
    {
        if (! Mode::isHub()) {
            $this->error('This runs on the club PC only. The website keeps everything.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays((int) config('sixpocket.hub.keep_days'));

        $counts = DB::transaction(function () use ($cutoff) {
            $counts = $this->pruneBills($cutoff);
            $counts['blocks'] = DB::table('station_blocks')->whereNotNull('ends_at')->where('ends_at', '<', $cutoff)
                ->whereNotIn('id', $this->waiting('station_blocks'))->delete();
            $counts['activity'] = DB::table('activity_log')->where('created_at', '<', $cutoff)
                ->whereNotIn('id', $this->waiting('activity_log'))->delete();
            $counts['paid-outs'] = DB::table('expenses')->where('created_at', '<', $cutoff)
                ->whereNotIn('id', $this->waiting('expenses'))->delete();
            // the latest count stays: the drawer's next period starts from it
            $latest = DB::table('cash_counts')->orderByDesc('counted_at')->orderByDesc('id')->value('id');
            $counts['cash counts'] = DB::table('cash_counts')->where('counted_at', '<', $cutoff)
                ->when($latest, fn ($q) => $q->where('id', '!=', $latest))
                ->whereNotIn('id', $this->waiting('cash_counts'))->delete();
            $counts['kitchen slips'] = DB::table('kitchen_slips')->where('created_at', '<', $cutoff)->delete();
            $counts['bookings'] = $this->pruneBookings();

            return $counts;
        });

        $this->line(collect($counts)->map(fn ($n, $what) => "{$what}: {$n}")->implode(', '));

        return self::SUCCESS;
    }

    /**
     * Paid bills older than the cutoff, with their games, time and payments,
     * when none of it is still waiting to be sent.
     *
     * @return array<string, int>
     */
    private function pruneBills($cutoff): array
    {
        $sessions = fn (array $bills) => DB::table('play_sessions')->whereIn('bill_id', $bills)->pluck('id')->all();

        // A split bill goes once its last share has gone: it holds their game.
        $shares = DB::table('bills')->whereNotNull('split_from_id')->select('split_from_id');
        $bills = DB::table('bills')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', Bill::PAID)->where('paid_at', '<', $cutoff))
                ->orWhere(fn ($q) => $q->where('status', Bill::SPLIT)->where('updated_at', '<', $cutoff)->whereNotIn('id', $shares)))
            ->whereNotIn('id', $this->waiting('bills'))
            ->pluck('id')
            ->filter(function (string $bill) use ($sessions) {
                $sessionIds = $sessions([$bill]);
                $children = [
                    'play_sessions' => $sessionIds,
                    'session_segments' => DB::table('session_segments')->whereIn('play_session_id', $sessionIds)->pluck('id')->all(),
                    'session_players' => DB::table('session_players')->whereIn('play_session_id', $sessionIds)->pluck('id')->all(),
                    'bill_lines' => DB::table('bill_lines')->where('bill_id', $bill)->pluck('id')->all(),
                    'payments' => DB::table('payments')->where('bill_id', $bill)->pluck('id')->all(),
                ];
                foreach ($children as $table => $ids) {
                    if ($ids !== [] && DB::table('sync_outbox')->where('table_name', $table)->whereIn('row_id', $ids)->exists()) {
                        return false;
                    }
                }

                return true;
            })
            ->values()->all();

        if ($bills === []) {
            return ['bills' => 0];
        }

        $sessionIds = $sessions($bills);
        DB::table('payments')->whereIn('bill_id', $bills)->delete();
        DB::table('bill_lines')->whereIn('bill_id', $bills)->delete();
        DB::table('session_segments')->whereIn('play_session_id', $sessionIds)->delete();
        DB::table('bookings')->whereIn('play_session_id', $sessionIds)->update(['play_session_id' => null]);
        DB::table('play_sessions')->whereIn('id', $sessionIds)->delete();

        return ['bills' => DB::table('bills')->whereIn('id', $bills)->delete()];
    }

    /**
     * Bookings that ended before the previous business day, unless still
     * waiting to be sent or one of the PC's kept games belongs to them.
     */
    private function pruneBookings(): int
    {
        $club = Club::current();
        $before = OpeningHours::businessDate($club, now())->subDay()->startOfDay();

        return DB::table('bookings')->where('ends_at', '<', $before)
            ->whereNotIn('id', $this->waiting('bookings'))
            ->whereNotIn('id', DB::table('play_sessions')->whereNotNull('booking_id')->select('booking_id'))
            ->delete();
    }

    private function waiting(string $table): Builder
    {
        return DB::table('sync_outbox')->where('table_name', $table)->select('row_id');
    }
}
