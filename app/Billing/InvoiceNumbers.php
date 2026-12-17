<?php

namespace App\Billing;

use App\Models\Club;
use App\Sync\SyncRecorder;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * GST invoice numbers: consecutive per club, restarting each financial
 * year (1 April, India time), at most 16 characters: SP1/2627/000123.
 */
class InvoiceNumbers
{
    public static function financialYear(CarbonInterface $at): string
    {
        $local = $at->copy()->setTimezone('Asia/Kolkata');
        $startYear = $local->month >= 4 ? $local->year : $local->year - 1;

        return substr((string) $startYear, -2).substr((string) ($startYear + 1), -2);
    }

    /**
     * Takes the next number. Call inside a transaction: the counter row
     * stays locked until it commits, so two bills can't get the same number.
     *
     * @return array{number: string, financial_year: string}
     */
    public function next(Club $club, CarbonInterface $paidAt): array
    {
        $year = self::financialYear($paidAt);
        $now = now();

        DB::table('invoice_counters')->insertOrIgnore([
            'club_id' => $club->id, 'financial_year' => $year, 'prefix' => $club->invoice_prefix, 'last_number' => 0,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $counter = DB::table('invoice_counters')
            ->where('club_id', $club->id)->where('financial_year', $year)
            ->lockForUpdate()->first();

        $number = $counter->last_number + 1;
        DB::table('invoice_counters')->where('id', $counter->id)->update(['last_number' => $number, 'updated_at' => $now]);
        SyncRecorder::invoiceCounter($club->id, $year);

        return [
            // the year keeps the prefix it started with
            'number' => sprintf('%s/%s/%06d', $counter->prefix ?? $club->invoice_prefix, $year, $number),
            'financial_year' => $year,
        ];
    }
}
