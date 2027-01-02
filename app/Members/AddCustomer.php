<?php

namespace App\Members;

use App\Counter\CounterException;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Customer;
use App\Models\User;
use App\Support\IndianMobile;
use Illuminate\Support\Facades\DB;

/**
 * Adds someone who hasn't booked or played yet, as a member when asked. A
 * number that is already known is left as it is, name and membership too:
 * whoever typed it sees who has it first. A new member's login code is in
 * $newCode of the result, this once.
 */
final class AddCustomer
{
    public function __construct(private MakeMember $makeMember) {}

    /** @return array{customer: Customer, added: bool, newCode: ?string} */
    public function handle(Club $club, string $name, string $phone, bool $member, User $by): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) {
            throw new CounterException('Enter their name (2 to 40 letters).');
        }
        $number = IndianMobile::normalize($phone)
            ?? throw new CounterException('Enter a 10-digit mobile number that starts with 6, 7, 8 or 9.');

        return DB::transaction(function () use ($club, $name, $number, $member, $by) {
            $customer = Customer::createOrFirst(['phone' => $number], ['name' => $name]);
            if (! $customer->wasRecentlyCreated) {
                return ['customer' => $customer, 'added' => false, 'newCode' => null];
            }
            // By name, not by id: the club PC and the website number customers differently.
            Activity::record('customer.added', $club, $by, ['customer' => $customer->name]);

            return [
                'customer' => $customer, 'added' => true,
                'newCode' => $member ? $this->makeMember->handle($club, $customer, $by)->newCode : null,
            ];
        });
    }
}
