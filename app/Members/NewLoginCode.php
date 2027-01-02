<?php

namespace App\Members;

use App\Counter\CounterException;
use App\Credit\CustomerLock;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Customer;
use App\Models\MemberLogin;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A new login code for a member who lost theirs, or who never had one. The old
 * one stops working and they are signed out everywhere. Staff may do this. Given
 * on the club PC, it works on the website once the PC has sent it (ApplyPush).
 */
final class NewLoginCode
{
    /** @return string the code, to pass on; it can't be read again */
    public function handle(Club $club, Customer $customer, User $by): string
    {
        if ($by->roleIn($club) === null) {
            throw new CounterException('Only the club’s staff can give a new login code.');
        }

        $code = DB::transaction(function () use ($club, $customer, $by) {
            CustomerLock::take($customer);
            $open = $customer->fresh()->openMemberships($club->id);
            if ($open->isEmpty()) {
                throw new CounterException('Make them a member first.');
            }

            // There can be two when the counter and the website each made one.
            $first = $open->first()->drawCode();
            foreach ($open as $membership) {
                $membership->fill($first->only('code_hash', 'code_made_at'))->save();
                MemberLogin::where('membership_id', $membership->id)->delete();
            }
            Activity::record('member.new_code', $first, $by);

            return $first->newCode;
        });
        SignInMember::forgetTries($customer->phone);

        return $code;
    }
}
