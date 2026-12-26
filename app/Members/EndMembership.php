<?php

namespace App\Members;

use App\Counter\CounterException;
use App\Credit\CustomerLock;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Customer;
use App\Models\MemberLogin;
use App\Models\Membership;
use App\Models\User;
use App\Support\Mode;
use Illuminate\Support\Facades\DB;

/**
 * Ends someone's membership, which signs them out everywhere. The owner
 * only, on the website: that is where members sign in.
 */
final class EndMembership
{
    public function handle(Club $club, Customer $customer, User $by): void
    {
        if (Mode::isHub() || $by->roleIn($club) !== Role::Owner) {
            throw new CounterException('Only the owner can end a membership, in the owner pages.');
        }

        DB::transaction(function () use ($club, $customer, $by) {
            CustomerLock::take($customer);
            self::end($customer, $by, $club);
        });
    }

    /** Ends every open membership, at one club or at all of them. */
    public static function end(Customer $customer, ?User $by, ?Club $club = null): void
    {
        $open = $customer->memberships()->whereNull('ended_at')
            ->when($club, fn ($q) => $q->where('club_id', $club->id))->get();

        foreach ($open as $membership) {
            $membership->update(['ended_at' => now(), 'ended_by' => $by?->id]);
            MemberLogin::where('membership_id', $membership->id)->delete();
        }
        foreach ($open->unique('club_id') as $membership) {
            Activity::record('member.ended', $membership, $by);
        }
    }
}
