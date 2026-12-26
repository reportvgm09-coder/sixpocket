<?php

namespace App\Printing;

use App\Counter\CounterException;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\KitchenSlip;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Puts every unsent item of a bill on one slip and prints it. The slip is
 * saved before the printer is tried, so a failed print is never lost.
 */
final class SendToKitchen
{
    public function __construct(private Kitchen $kitchen, private PrinterSettings $settings, private PrintSlip $print) {}

    public function handle(Bill $bill, ?string $note, User $by): KitchenSlip
    {
        $note = Str::limit(trim((string) $note), 120, '') ?: null;

        $slip = DB::transaction(function () use ($bill, $note, $by) {
            $bill = Bill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($bill->status === Bill::CANCELLED) {
                throw new CounterException('This bill was cancelled.');
            }
            $unsent = $this->kitchen->unsent($bill);
            if (! $unsent) {
                throw new CounterException('Nothing new for the kitchen.');
            }
            if (! $this->settings->kitchen()) {
                throw new CounterException('Choose a kitchen printer first.');
            }

            $items = array_map(fn (array $u) => ['qty' => $u['qty'], 'name' => $u['line']->description], $unsent);
            foreach ($unsent as ['line' => $line]) {
                $line->update(['sent_qty' => $line->qty]);
            }

            $slip = $this->kitchen->slip($bill, KitchenSlip::ORDER, $items, $note, $by);
            Activity::record('kitchen.sent', $bill, $by, ['slip' => $slip->number]);

            return $slip;
        });

        $this->print->handle($slip);

        return $slip;
    }
}
