<?php

namespace App\Counter;

use App\Credit\Customers;
use App\Models\Bill;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Says whose bill an open bill is. A blank number takes the customer off.
 */
final class SetBillCustomer
{
    public function __construct(private Customers $customers) {}

    public function handle(Bill $bill, string $phone, ?string $name, User $by): Bill
    {
        return DB::transaction(function () use ($bill, $phone, $name) {
            $bill = Locks::editableBill($bill);

            if (trim($phone) === '') {
                $bill->update(['customer_id' => null]);

                return $bill;
            }

            // A walk-in's typed name is theirs; a name from another customer isn't.
            $name ??= $bill->customer_id === null ? $bill->customer_name : null;
            $customer = $this->customers->forPhone($phone);
            if ($customer->name === Customer::UNNAMED && filled($name)) {
                $customer->update(['name' => trim($name)]);
            }

            $bill->update([
                'customer_id' => $customer->id,
                'customer_name' => $customer->name === Customer::UNNAMED ? $bill->customer_name : $customer->name,
            ]);

            return $bill;
        });
    }
}
