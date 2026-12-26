<?php

namespace App\Credit;

use App\Counter\CounterException;
use App\Members\EndMembership;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\LoginCode;
use App\Models\User;
use App\Sync\CustomerSync;
use Illuminate\Support\Facades\DB;

/**
 * Deletes someone's name and number. Their account entries stay, unnamed, and
 * bills keep their own copy of the name, because tax invoices must be kept.
 */
final class RemoveCustomerDetails
{
    public function handle(Customer $customer, ?User $by): void
    {
        DB::transaction(function () use ($customer, $by) {
            CustomerLock::take($customer);

            if (self::hasBalance($customer)) {
                throw new CounterException("Settle what's owed before deleting their details.");
            }

            LoginCode::where('phone', $customer->phone)->delete();
            $customer->update(['name' => CustomerSync::REMOVED, 'phone' => null, 'blocked_at' => null, 'whatsapp_user_id' => null]);
            EndMembership::end($customer, $by);
            $customer->bookings()->whereNotNull('guest_name')->get()
                ->each(fn (Booking $booking) => $booking->update(['guest_name' => null]));
            CreditAccount::where('customer_id', $customer->id)->get()
                ->each(fn (CreditAccount $account) => $account->update(['active' => false, 'limit_paise' => 0]));
            Activity::record('customer.removed', $customer, $by);
        });
    }

    /** Whether money is owed either way, at any club. */
    public static function hasBalance(Customer $customer): bool
    {
        return CreditEntry::where('customer_id', $customer->id)->toBase()
            ->selectRaw('club_id')->groupBy('club_id')->havingRaw('SUM(amount_paise) <> 0')
            ->get()->isNotEmpty();
    }
}
