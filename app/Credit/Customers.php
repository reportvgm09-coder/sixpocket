<?php

namespace App\Credit;

use App\Counter\CounterException;
use App\Models\Bill;
use App\Models\Club;
use App\Models\Customer;
use App\Support\IndianMobile;
use App\Support\Mode;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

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

    /** Games they played, and the bills they paid for anything else. The club PC only keeps the last 90 days. */
    public function visits(Club $club, Customer $customer): int
    {
        return $customer->games()->where('play_sessions.club_id', $club->id)->whereNotNull('ended_at')->count()
            + $this->paid($club, $customer)->notForOwnGame()->count();
    }

    public function lastVisit(Club $club, Customer $customer): ?CarbonImmutable
    {
        $last = max($customer->games()->where('play_sessions.club_id', $club->id)->max('ended_at'), $this->paid($club, $customer)->max('paid_at'));

        return $last ? CarbonImmutable::parse($last) : null;
    }

    /** @return Builder<Bill> */
    private function paid(Club $club, Customer $customer): Builder
    {
        return Bill::where('club_id', $club->id)->where('customer_id', $customer->id)->where('status', Bill::PAID);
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
