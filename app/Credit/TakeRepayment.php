<?php

namespace App\Credit;

use App\Counter\CounterException;
use App\Models\Activity;
use App\Models\Club;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Money a customer pays towards what they owe.
 */
final class TakeRepayment
{
    /**
     * @param  ?string  $token  becomes the entry's id, so a request sent twice records once
     */
    public function handle(Club $club, Customer $customer, int $paise, string $method, User $by, string $source = CreditEntry::COUNTER, ?string $token = null): CreditEntry
    {
        if ($paise <= 0) {
            throw new CounterException('Enter the amount in rupees.');
        }
        if (! array_key_exists($method, CreditEntry::METHODS)) {
            throw new CounterException('Pay by cash, UPI or card.');
        }

        return DB::transaction(function () use ($club, $customer, $paise, $method, $by, $source, $token) {
            CustomerLock::take($customer);

            if ($token && ($repeat = CreditEntry::find($token))) {
                if ($repeat->club_id !== $club->id || $repeat->customer_id !== $customer->id) {
                    throw new CounterException('Please try again.');
                }

                return $repeat;
            }

            $owed = Balance::of($club, $customer);
            if ($owed <= 0) {
                throw new CounterException("They don't owe anything.");
            }
            if ($paise > $owed) {
                throw new CounterException('They owe '.Money::format($owed).'. Take that much or less.');
            }

            $entry = new CreditEntry([
                'club_id' => $club->id, 'customer_id' => $customer->id, 'type' => CreditEntry::REPAYMENT,
                'amount_paise' => -$paise, 'method' => $method, 'user_id' => $by->id, 'source' => $source,
            ]);
            if ($token) {
                $entry->id = $token;
            }
            $entry->save();

            Activity::record('credit.repaid', $entry, $by, [
                'customer' => $customer->displayName(), 'amount_paise' => $paise, 'method' => $method,
            ]);

            return $entry;
        });
    }
}
