<?php

namespace App\Members;

use App\Counter\CounterException;
use App\Credit\CustomerLock;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\User;
use App\Support\Mode;
use Illuminate\Support\Facades\DB;

/**
 * The owner chooses a member's type, and whether they can play on credit.
 */
final class SetMembership
{
    public function handle(Club $club, Customer $customer, User $by, string $type, bool $credit): void
    {
        if (Mode::isHub() || $by->roleIn($club) !== Role::Owner) {
            throw new CounterException('Only the owner can change a membership, in the owner pages.');
        }
        if (! array_key_exists($type, Membership::TYPES)) {
            throw new CounterException('Choose Member or Exclusive.');
        }

        DB::transaction(function () use ($club, $customer, $by, $type, $credit) {
            CustomerLock::take($customer);
            $open = $customer->fresh()->openMemberships($club->id);
            if ($open->isEmpty()) {
                throw new CounterException('Make them a member first.');
            }

            // There can be two when the counter and the website each made one.
            $changed = $open->map(function (Membership $membership) use ($type, $credit) {
                $membership->fill(['type' => $type, 'credit' => $credit]);

                return $membership->isDirty() && $membership->save();
            });

            if ($changed->contains(true)) {
                Activity::record('member.changed', $open->first(), $by, [
                    'customer' => $customer->displayName(), 'type' => Membership::TYPES[$type], 'credit' => $credit,
                ]);
            }
        });
    }
}
