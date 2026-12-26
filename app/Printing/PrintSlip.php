<?php

namespace App\Printing;

use App\Models\KitchenSlip;

/**
 * Prints a saved slip: the first time, again after a failure, or as a copy.
 */
final class PrintSlip
{
    public function __construct(private Printers $printers, private PrinterSettings $settings, private SlipPage $page) {}

    public function handle(KitchenSlip $slip, bool $copy = false): bool
    {
        // A second tap on Try again must not send the order twice.
        if (! $copy && $slip->printed_at) {
            return true;
        }
        $printer = $this->settings->kitchen();
        if (! $printer || ! $this->printers->print($printer, $this->page->html($slip, $copy))) {
            return false;
        }
        if (! $slip->printed_at) {
            $slip->update(['printed_at' => now()]);
        }

        return true;
    }
}
