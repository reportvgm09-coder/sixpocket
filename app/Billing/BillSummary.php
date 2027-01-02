<?php

namespace App\Billing;

use App\Counter\SessionCharges;
use App\Models\Bill;
use App\Models\BillLine;
use Carbon\CarbonInterface;

/**
 * A bill as it stands: its saved lines, plus the time so far on any session
 * still running, with the totals worked out. Nothing is saved.
 */
final class BillSummary
{
    /**
     * @return array{
     *     lines: list<array{id: ?string, player_id: ?string, type: string, description: string, qty: int, unit_paise: int, amount_paise: int, rate_bp: int, running: bool, discount_share_paise: int, net_paise: int, taxable_paise: int, cgst_paise: int, sgst_paise: int}>,
     *     subtotal_paise: int, discount_paise: int, round_off_paise: int, total_paise: int,
     *     tax_by_rate: array<int, array{taxable_paise: int, cgst_paise: int, sgst_paise: int}>,
     *     running: bool
     * }
     */
    public static function for(Bill $bill, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $rows = $bill->lines()->with('taxCategory')->get()->map(fn (BillLine $line) => [
            'id' => $line->id,
            'player_id' => $line->session_player_id,
            'type' => $line->type,
            'description' => $line->description,
            'qty' => $line->qty,
            'unit_paise' => $line->unit_paise,
            'amount_paise' => $line->total_paise,
            'rate_bp' => $line->tax_rate_bp ?? $line->taxCategory->rate_bp ?? 0,
            'running' => false,
        ])->all();

        $running = $bill->isOpen()
            ? $bill->sessions()->whereNull('ended_at')->get()
            : collect();

        foreach ($running as $session) {
            foreach (SessionCharges::lines($session, $now) as $line) {
                $rows[] = [
                    'id' => null,
                    'player_id' => null,
                    'type' => BillLine::TIME,
                    'description' => $line['description'],
                    'qty' => 1,
                    'unit_paise' => $line['amount_paise'],
                    'amount_paise' => $line['amount_paise'],
                    'rate_bp' => $line['segment']->taxCategory?->rate_bp ?? 0,
                    'running' => true,
                ];
            }
        }

        $totals = BillMath::totals($rows, $bill->discount());
        $totals['lines'] = array_map(fn (array $row, array $gst) => $row + $gst, $rows, $totals['lines']);
        $totals['running'] = $running->isNotEmpty();

        return $totals;
    }
}
