<?php

namespace App\Printing;

use App\Models\Bill;

/**
 * The tax invoice as a self-contained page for an 80 mm roll.
 */
final class ReceiptPage
{
    public function html(Bill $bill): string
    {
        $bill->loadMissing('club', 'lines', 'payments');

        return view('print.receipt', [
            'bill' => $bill,
            'club' => $bill->club,
            'taxByRate' => $bill->taxByRate(),
        ])->render();
    }
}
