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
 * The owner records money given back to a customer the club owed. Cash given
 * from the drawer is paid out at the counter as well.
 */
final class Refund
{
    public function handle(Club $club, Customer $customer, int $paise, User $by): CreditEntry
    {
        if ($by->roleIn($club) !== Role::Owner) {
            throw new CounterException('Only the owner can record a refund.');
        }
        if ($paise <= 0) {
            throw new CounterException('Enter the amount in rupees.');
        }

        return DB::transaction(function () use ($club, $customer, $paise, $by) {
            CustomerLock::take($customer);

            $clubOwes = max(0, -Balance::of($club, $customer));
            if ($paise > $clubOwes) {
                throw new CounterException('The club owes them '.Money::format($clubOwes).'. Record that much or less.');
            }

            $entry = CreditEntry::create([
                'club_id' => $club->id, 'customer_id' => $customer->id, 'type' => CreditEntry::REFUND,
                'amount_paise' => $paise, 'user_id' => $by->id, 'source' => CreditEntry::PANEL,
            ]);
            Activity::record('credit.refunded', $entry, $by, ['customer' => $customer->displayName(), 'amount_paise' => $paise]);

            return $entry;
        });
    }
}
