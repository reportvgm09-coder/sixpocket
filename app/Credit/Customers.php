<?php

namespace App\Credit;

use App\Counter\CounterException;
use App\Models\Bill;
use App\Models\Club;
use App\Models\Customer;
use App\Support\IndianMobile;
use App\Support\Mode;
use App\Support\Money;

/**
 * Customers as the counter knows them: by mobile number.
 */
final class Customers
{
    /**
     * The customer with this number, made if new. A typed name replaces the
     * one known.
     */
    public function forPhone(string $typed, ?string $name = null): Customer
    {
        $phone = IndianMobile::normalize($typed) ?? throw new CounterException('Enter a 10-digit mobile number.');
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));

        $customer = Customer::where('phone', $phone)->first()
            ?? Customer::createOrFirst(['phone' => $phone], ['name' => $name !== '' ? $name : Customer::UNNAMED]);
        if ($name !== '' && $customer->name !== $name) {
            $customer->update(['name' => $name]);
        }

        return $customer;
    }

    /** Paid bills at the club. The club PC only keeps the last 90 days. */
    public function visits(Club $club, Customer $customer): int
    {
        return Bill::where('club_id', $club->id)->where('customer_id', $customer->id)->where('status', Bill::PAID)->count();
    }

    /** "8 visits · owes ₹450 · 1 no-show" */
    public function summary(Club $club, Customer $customer): string
    {
        $visits = $this->visits($club, $customer);
        $balance = Balance::of($club, $customer);
        $window = Mode::isHub() ? ' ('.config('sixpocket.hub.keep_days').' days)' : '';

        $parts = array_filter([
            $visits ? $visits.($visits === 1 ? ' visit' : ' visits').$window : null,
            $balance > 0 ? 'owes '.Money::format($balance) : null,
            $balance < 0 ? 'club owes '.Money::format(-$balance) : null,
            $customer->no_shows ? $customer->no_shows.($customer->no_shows === 1 ? ' no-show' : ' no-shows') : null,
        ]);

        return $parts ? implode(' · ', $parts) : 'New customer';
    }
}
