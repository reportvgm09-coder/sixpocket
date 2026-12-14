<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Customer;
use Illuminate\Console\Command;

/**
 * The privacy notice promises customer details are kept for 12 months after
 * their last booking. After that the name becomes "Removed" and the number is
 * cleared; the bookings stay, unnamed. Bills keep their own copy of the name,
 * because tax invoices must be kept.
 */
class PruneCustomersCommand extends Command
{
    protected $signature = 'customers:prune';

    protected $description = "Remove the name and number of customers who haven't booked for 12 months";

    public const KEEP_MONTHS = 12;

    public function handle(): int
    {
        $cutoff = now()->subMonths(self::KEEP_MONTHS);
        $removed = 0;

        Customer::whereNotNull('phone')
            ->whereDoesntHave('bookings', fn ($q) => $q->where('ends_at', '>', $cutoff))
            // a customer with no bookings at all goes 12 months after they were added
            ->where(fn ($q) => $q->whereHas('bookings')->orWhere('created_at', '<', $cutoff))
            ->orderBy('id')
            ->each(function (Customer $customer) use (&$removed) {
                $customer->update(['name' => 'Removed', 'phone' => null, 'blocked_at' => null]);
                Activity::record('customer.removed', $customer, null);
                $removed++;
            });

        $this->info("Removed the details of {$removed} customers.");

        return self::SUCCESS;
    }
}
