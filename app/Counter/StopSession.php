<?php

namespace App\Counter;

use App\Models\Activity;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\Booking;
use App\Models\PlaySession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Stops the clock and puts the time on the session's bill, one line per
 * part (a PS5 player switch or a move starts a new part).
 */
final class StopSession
{
    public function handle(PlaySession $session, User $by, ?CarbonInterface $at = null): Bill
    {
        return DB::transaction(function () use ($session, $by, $at) {
            $session = Locks::runningSession($session);
            $now = self::stopsAt($session, $at);

            $session->segments()->whereNull('ended_at')->update(['ended_at' => $now]);
            $session->update(['ended_at' => $now, 'ended_by' => $by->id]);

            $lines = SessionCharges::lines($session, $now);
            foreach ($lines as $line) {
                BillLine::create([
                    'bill_id' => $session->bill_id,
                    'type' => BillLine::TIME,
                    'description' => $line['description'],
                    'session_segment_id' => $line['segment']->id,
                    'qty' => 1,
                    'unit_paise' => $line['amount_paise'],
                    'total_paise' => $line['amount_paise'],
                    'minutes' => $line['minutes'],
                    'tax_category_id' => $line['segment']->tax_category_id,
                ]);
            }

            if ($session->booking_id) {
                Booking::whereKey($session->booking_id)->update(['status' => Booking::COMPLETED]);
            }

            Activity::record('session.stopped', $session, $by, [
                'minutes' => array_sum(array_column($lines, 'minutes')),
                'amount_paise' => array_sum(array_column($lines, 'amount_paise')),
            ]);

            return $session->bill()->with('lines')->firstOrFail();
        });
    }

    /** When the button was pressed, but not before the last change to the game, nor later than now. */
    private static function stopsAt(PlaySession $session, ?CarbonInterface $at): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        if ($at === null || $at->greaterThan($now)) {
            return $now;
        }

        return CarbonImmutable::instance($at)->max($session->currentSegment()->started_at);
    }
}
