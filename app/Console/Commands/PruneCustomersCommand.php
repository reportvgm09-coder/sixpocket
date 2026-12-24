<?php

namespace App\Console\Commands;

use App\Credit\RemoveCustomerDetails;
use App\Models\Bill;
use App\Models\Customer;
use Illuminate\Console\Command;

/**
 * The privacy notice promises customer details are kept for 12 months after
 * their last booking or visit, and longer only while money is owed. After
 * that the name becomes "Removed" and the number is cleared; the bookings
 * stay, unnamed.
 */
class PruneCustomersCommand extends Command
{
    protected $signature = 'customers:prune';

    protected $description = "Remove the name and number of customers who haven't booked or visited for 12 months";

    public const KEEP_MONTHS = 12;

    public function handle(RemoveCustomerDetails $remove): int
    {
        $cutoff = now()->subMonths(self::KEEP_MONTHS);
        $removed = 0;

        Customer::whereNotNull('phone')
            ->whereDoesntHave('bookings', fn ($q) => $q->where('ends_at', '>', $cutoff))
            ->whereNotIn('id', Bill::whereNotNull('customer_id')->where('paid_at', '>', $cutoff)->select('customer_id'))
            // a customer with no bookings at all goes 12 months after they were added
            ->where(fn ($q) => $q->whereHas('bookings')->orWhere('created_at', '<', $cutoff))
            ->lazyById()
            ->each(function (Customer $customer) use (&$removed, $remove) {
                if (RemoveCustomerDetails::hasBalance($customer)) {
                    return;
                }
                $remove->handle($customer, null);
                $removed++;
            });

        $this->info("Removed the details of {$removed} customers.");

        return self::SUCCESS;
    }
}
