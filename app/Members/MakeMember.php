<?php

namespace App\Members;

use App\Counter\CounterException;
use App\Credit\CustomerLock;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Makes a customer a member of the club. Staff may do this, and it works on
 * the club PC without internet. A new member's login code is in $newCode,
 * this once, for whoever made them to pass on.
 */
final class MakeMember
{
    /** @param  ?string  $name  replaces the one known, when given */
    public function handle(Club $club, Customer $customer, User $by, ?string $name = null): Membership
    {
        return DB::transaction(function () use ($club, $customer, $by, $name) {
            CustomerLock::take($customer);
            $customer = $customer->fresh();

            if ($customer->phone === null) {
                throw new CounterException('Add their mobile number first.');
            }

            $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));
            if ($name !== '' && $name !== $customer->name) {
                if (mb_strlen($name) < 2 || mb_strlen($name) > 40) {
                    throw new CounterException('Enter their name (2 to 40 letters).');
                }
                $customer->update(['name' => $name]);
            }
            if ($customer->name === Customer::UNNAMED) {
                throw new CounterException('Enter their name first.');
            }

            if ($current = Membership::current($club, $customer)) {
                return $current;
            }

            $membership = (new Membership(['club_id' => $club->id, 'customer_id' => $customer->id, 'added_by' => $by->id]))->drawCode();
            $membership->save();
            Activity::record('member.added', $membership, $by, ['customer' => $customer->name]);

            return $membership;
        });
    }
}
