<?php

namespace App\Credit;

use App\Models\Customer;

/** Takes the customer's row, so two changes to one account happen in turn. */
final class CustomerLock
{
    public static function take(Customer $customer): void
    {
        Customer::whereKey($customer->id)->lockForUpdate()->first();
    }
}
