<?php

namespace App\Credit;

use App\Counter\CounterException;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The owner gives up on part of a debt, and says why.
 */
final class WriteOff
{
    public function handle(Club $club, Customer $customer, int $paise, string $reason, User $by): CreditEntry
    {
        if ($by->roleIn($club) !== Role::Owner) {
            throw new CounterException('Only the owner can write off a debt.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 120) {
            throw new CounterException("Say why it's written off.");
        }
        if ($paise <= 0) {
            throw new CounterException('Enter the amount in rupees.');
        }

        return DB::transaction(function () use ($club, $customer, $paise, $reason, $by) {
            CustomerLock::take($customer);

            $owed = max(0, Balance::of($club, $customer));
            if ($paise > $owed) {
                throw new CounterException('They owe '.Money::format($owed).'. Write off that much or less.');
            }

            $entry = CreditEntry::create([
                'club_id' => $club->id, 'customer_id' => $customer->id, 'type' => CreditEntry::WRITE_OFF,
                'amount_paise' => -$paise, 'note' => $reason, 'user_id' => $by->id, 'source' => CreditEntry::PANEL,
            ]);
            Activity::record('credit.written_off', $entry, $by, [
                'customer' => $customer->displayName(), 'amount_paise' => $paise, 'reason' => $reason,
            ]);

            return $entry;
        });
    }
}
