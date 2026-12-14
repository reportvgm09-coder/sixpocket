<?php

namespace App\Counter;

use App\Billing\Segment;
use App\Billing\TimeCharge;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\PlaySession;
use App\Models\SessionSegment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Stops the clock and puts the time on the session's bill, one line per
 * part (a PS5 player switch or a move starts a new part).
 */
final class StopSession
{
    public function handle(PlaySession $session, User $by): Bill
    {
        return DB::transaction(function () use ($session, $by) {
            $session = Locks::runningSession($session);
            $now = now();

            $session->segments()->whereNull('ended_at')->update(['ended_at' => $now]);
            $session->update(['ended_at' => $now, 'ended_by' => $by->id]);

            $segments = $session->segments()->with('station')->get();
            $charges = TimeCharge::lines(
                $segments->map(fn (SessionSegment $s) => new Segment(
                    $s->rate_paise_per_hour, $s->started_at, $s->ended_at, $s->label(),
                ))->all(),
                (int) config('sixpocket.billing_minimum_minutes'),
            );

            foreach ($segments as $i => $segment) {
                $charge = $charges[$i];
                if ($charge['minutes'] === 0) {
                    continue; // a switch or move in the last half minute
                }

                BillLine::create([
                    'bill_id' => $session->bill_id,
                    'type' => BillLine::TIME,
                    'description' => "{$charge['label']} · {$charge['minutes']} min",
                    'session_segment_id' => $segment->id,
                    'qty' => 1,
                    'unit_paise' => $charge['amount_paise'],
                    'total_paise' => $charge['amount_paise'],
                    'minutes' => $charge['minutes'],
                    'tax_category_id' => $segment->tax_category_id,
                ]);
            }

            Activity::record('session.stopped', $session, $by, [
                'minutes' => array_sum(array_column($charges, 'minutes')),
                'amount_paise' => array_sum(array_column($charges, 'amount_paise')),
            ]);

            return $session->bill()->with('lines')->firstOrFail();
        });
    }
}
