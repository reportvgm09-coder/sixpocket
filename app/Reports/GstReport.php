<?php

namespace App\Reports;

use App\Models\Bill;
use App\Models\Club;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The GST report for the accountant (admin design, 7.2; main design, 8.1).
 * Every figure is the tax stored on each bill line when it was paid. The
 * invoice count and numbers include cancelled invoices, which are listed;
 * their figures are left out. Unlike takings, invoices go by the calendar
 * date printed on them, as GST returns do: a bill paid at 12:30 AM on
 * 1 April is in April, with April's invoice number.
 */
final class GstReport
{
    /**
     * @return array{from: string, to: string, invoices: int, first: ?string, last: ?string, cancelled: list<string>, by_rate: list<array{rate_bp: int, taxable_paise: int, cgst_paise: int, sgst_paise: int, total_paise: int}>, by_code: list<array{hsn_sac: string, taxable_paise: int, cgst_paise: int, sgst_paise: int, total_paise: int}>, b2b: list<array{invoice_number: string, buyer_gstin: string, buyer_name: string, taxable_paise: int, tax_paise: int, total_paise: int}>}
     */
    public static function for(Club $club, DayRange $range): array
    {
        $bills = DB::table('bills')->where('club_id', $club->id)
            ->whereIn('status', [Bill::PAID, Bill::CANCELLED])
            ->where('paid_at', '>=', $range->from)->where('paid_at', '<', $range->to->addDay());

        $issued = (clone $bills)->orderBy('paid_at')->orderBy('invoice_number')->get(['invoice_number', 'status']);
        $paid = (clone $bills)->where('status', Bill::PAID)->select('id');
        $lines = fn () => DB::table('bill_lines as l')->joinSub($paid, 'b', 'b.id', '=', 'l.bill_id');
        $sums = 'sum(coalesce(l.taxable_paise, 0)) as taxable, sum(coalesce(l.cgst_paise, 0)) as cgst, sum(coalesce(l.sgst_paise, 0)) as sgst';
        $figures = fn ($row) => [
            'taxable_paise' => (int) $row->taxable,
            'cgst_paise' => (int) $row->cgst,
            'sgst_paise' => (int) $row->sgst,
            'total_paise' => (int) $row->taxable + (int) $row->cgst + (int) $row->sgst,
        ];

        $byRate = $lines()->groupBy('l.tax_rate_bp')->orderBy('l.tax_rate_bp')
            ->selectRaw('coalesce(l.tax_rate_bp, 0) as rate_bp, '.$sums)->get()
            ->map(fn ($row) => ['rate_bp' => (int) $row->rate_bp] + $figures($row))->all();
        $byCode = $lines()->groupBy('l.hsn_sac')->orderBy('l.hsn_sac')
            ->selectRaw("coalesce(l.hsn_sac, '') as hsn_sac, ".$sums)->get()
            ->map(fn ($row) => ['hsn_sac' => (string) $row->hsn_sac] + $figures($row))->all();

        $b2b = DB::table('bills as bl')
            ->joinSub((clone $bills)->where('status', Bill::PAID)->whereNotNull('buyer_gstin')->select('id'), 'b', 'b.id', '=', 'bl.id')
            ->leftJoin('bill_lines as l', 'l.bill_id', '=', 'bl.id')
            ->groupBy('bl.id', 'bl.invoice_number', 'bl.buyer_gstin', 'bl.buyer_name', 'bl.total_paise', 'bl.paid_at')
            ->orderBy('bl.paid_at')
            ->selectRaw('bl.invoice_number, bl.buyer_gstin, bl.buyer_name, bl.total_paise, '.$sums)->get()
            ->map(fn ($row) => [
                'invoice_number' => (string) $row->invoice_number,
                'buyer_gstin' => (string) $row->buyer_gstin,
                'buyer_name' => (string) $row->buyer_name,
                'taxable_paise' => (int) $row->taxable,
                'tax_paise' => (int) $row->cgst + (int) $row->sgst,
                'total_paise' => (int) $row->total_paise,
            ])->all();

        return [
            'from' => $range->from->toDateString(),
            'to' => $range->to->toDateString(),
            'invoices' => $issued->count(),
            'first' => $issued->first()?->invoice_number,
            'last' => $issued->last()?->invoice_number,
            'cancelled' => $issued->where('status', Bill::CANCELLED)->pluck('invoice_number')->values()->all(),
            'by_rate' => $byRate,
            'by_code' => $byCode,
            'b2b' => $b2b,
        ];
    }

    /**
     * The summary, then one block per rate, per code and the B2B invoices.
     */
    public static function csv(array $report): string
    {
        $figures = fn (array $r) => [Csv::rupees($r['taxable_paise']), Csv::rupees($r['cgst_paise']), Csv::rupees($r['sgst_paise']), Csv::rupees($r['total_paise'])];

        return Csv::write([
            ['GST report', $report['from'], $report['to']],
            ['Invoices', $report['invoices'], 'First', $report['first'], 'Last', $report['last']],
            ['Cancelled invoices', implode(' ', $report['cancelled'])],
            [],
            ['GST rate', 'Taxable value', 'CGST', 'SGST', 'Total'],
            ...array_map(fn ($r) => [Money::rate($r['rate_bp']), ...$figures($r)], $report['by_rate']),
            [],
            ['HSN/SAC', 'Taxable value', 'CGST', 'SGST', 'Total'],
            ...array_map(fn ($r) => [$r['hsn_sac'], ...$figures($r)], $report['by_code']),
            [],
            ['Invoice', 'Buyer GSTIN', 'Buyer name', 'Taxable value', 'GST', 'Total'],
            ...array_map(fn ($r) => [$r['invoice_number'], $r['buyer_gstin'], $r['buyer_name'],
                Csv::rupees($r['taxable_paise']), Csv::rupees($r['tax_paise']), Csv::rupees($r['total_paise'])], $report['b2b']),
        ]);
    }
}
