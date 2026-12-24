<?php

use App\Counter\AddMenuItem;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Credit\Balance;
use App\Credit\CreditRefused;
use App\Credit\Customers;
use App\Credit\TakeRepayment;
use App\Credit\UndoRepayment;
use App\Hub\HubState;
use App\Models\Bill;
use App\Models\Club;
use App\Models\CreditAccount;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->transport = new InProcessTransport;
});

/** A ₹500 café bill on the club PC, paid on credit. */
function creditBillOnPc(string $phone, string $name = 'Ravi', ?User $by = null): Bill
{
    return onHub(function () use ($phone, $name, $by) {
        $club = Club::current();
        $by ??= User::where('phone', '+919123456789')->firstOrFail();
        $bill = app(OpenCafeBill::class)->handle($club, $by);
        app(AddMenuItem::class)->handle($bill, MenuItem::where('name', 'Platter')->firstOrFail(), $by);
        $bill->update(['customer_id' => app(Customers::class)->forPhone($phone, $name)->id]);

        return app(PayBill::class)->handle($bill->fresh(), ['credit' => 50000], $by);
    });
}

function customer(string $phone = '+919876543210'): Customer
{
    return Customer::where('phone', $phone)->firstOrFail();
}

function owed(string $phone = '+919876543210'): int
{
    return Balance::of(Club::current(), customer($phone));
}

function approveOnCloud(string $phone = '9876543210', int $rupees = 2000): Customer
{
    return onCloud(function () use ($phone, $rupees) {
        menuItem(Club::current(), 'Platter', 500); // the menu comes from the website
        $customer = app(Customers::class)->forPhone($phone, 'Ravi');
        CreditAccount::updateOrCreate(
            ['club_id' => Club::current()->id, 'customer_id' => $customer->id],
            ['active' => true, 'limit_paise' => $rupees * 100],
        );

        return $customer;
    });
}

it('sends a walk-in, their credit bill and a repayment up', function () {
    $staff = pairedPc($this->transport);
    approveOnCloud();
    syncPc();

    $bill = creditBillOnPc('9876543210');
    onHub(fn () => app(TakeRepayment::class)->handle(Club::current(), customer(), 20000, 'cash', User::findOrFail($staff->id)));
    syncPc();

    onCloud(function () use ($bill) {
        expect(owed())->toBe(30000)
            ->and(Customer::where('phone', '+919876543210')->count())->toBe(1)
            ->and(Bill::find($bill->id)->customer_id)->toBe(customer()->id);
    });
    expect(onHub(fn () => owed()))->toBe(30000);
});

it('brings approvals and owner repayments down, and enforces the limit offline', function () {
    pairedPc($this->transport);
    approveOnCloud(rupees: 600);
    syncPc();
    creditBillOnPc('9876543210');
    syncPc();

    onCloud(fn () => app(TakeRepayment::class)->handle(
        Club::current(), customer(), 10000, 'upi', User::factory()->owner(Club::current())->create(), CreditEntry::PANEL,
    ));
    syncPc();
    expect(onHub(fn () => owed()))->toBe(40000);

    expect(fn () => creditBillOnPc('9876543210'))->toThrow(CreditRefused::class, '₹200 of ₹600 left.');
});

it('merges one number added on both sides, keeping the website\'s record', function () {
    pairedPc($this->transport);
    $website = onCloud(fn () => app(Customers::class)->forPhone('9876543210', 'Ravi Kumar'));
    onCloud(fn () => $website->update(['blocked_at' => now()]));
    onHub(fn () => app(Customers::class)->forPhone('9876543210', 'Ravi'));

    syncPc();
    syncPc();

    $uid = onCloud(function () use ($website) {
        expect(Customer::count())->toBe(1)->and(customer()->uid)->toBe($website->uid)->and(customer()->blocked_at)->not->toBeNull();

        return customer()->uid;
    });
    onHub(function () use ($uid) {
        expect(Customer::count())->toBe(1)->and(customer()->uid)->toBe($uid)->and(customer()->blocked_at)->not->toBeNull();
    });
});

it('doesn\'t restore a removed customer from a stale PC copy', function () {
    pairedPc($this->transport);
    $uid = onCloud(fn () => app(Customers::class)->forPhone('9876543210', 'Ravi'))->uid;
    syncPc();

    onCloud(fn () => customer()->update(['name' => 'Removed', 'phone' => null]));
    onHub(fn () => customer()->update(['name' => 'Ravi S']));
    syncPc();
    syncPc();

    onCloud(function () use ($uid) {
        expect(Customer::where('uid', $uid)->sole())->name->toBe('Removed')->phone->toBeNull()
            ->and(Customer::count())->toBe(1);
    });
    onHub(function () use ($uid) {
        expect(Customer::where('uid', $uid)->sole())->name->toBe('Removed')->phone->toBeNull();
    });
});

it('sends an undone repayment as a deletion, and doesn\'t bring it back', function () {
    $staff = pairedPc($this->transport);
    approveOnCloud();
    syncPc();
    creditBillOnPc('9876543210');
    $entry = onHub(fn () => app(TakeRepayment::class)->handle(Club::current(), customer(), 20000, 'cash', User::findOrFail($staff->id)));
    syncPc();

    onHub(fn () => app(UndoRepayment::class)->handle($entry->fresh(), User::findOrFail($staff->id), now()));
    syncPc();
    $this->travel(11)->minutes();
    syncPc(); // a full refresh

    expect(onHub(fn () => owed()))->toBe(50000)
        ->and(onCloud(fn () => CreditEntry::find($entry->id)))->toBeNull();
});

it('refuses a PC change to an entry made in the owner pages', function () {
    $staff = pairedPc($this->transport);
    approveOnCloud();
    syncPc();
    creditBillOnPc('9876543210');
    syncPc();
    $panel = onCloud(fn () => app(TakeRepayment::class)->handle(
        Club::current(), customer(), 10000, 'upi', User::findOrFail($staff->id), CreditEntry::PANEL,
    ));
    syncPc();

    onHub(fn () => CreditEntry::findOrFail($panel->id)->delete());
    syncPc();

    expect(onCloud(fn () => CreditEntry::find($panel->id)))->not->toBeNull()
        ->and(onHub(fn () => HubState::load()->stopped))->toContain('made at the counter');
});

it('gives a newly paired PC every customer, account and entry', function () {
    onCloud(function () {
        $club = readyClub();
        $customer = app(Customers::class)->forPhone('9876543210', 'Ravi');
        CreditAccount::create(['club_id' => $club->id, 'customer_id' => $customer->id, 'active' => true, 'limit_paise' => 200000]);
        CreditEntry::create(['club_id' => $club->id, 'customer_id' => $customer->id, 'type' => 'charge', 'amount_paise' => 12300, 'source' => 'counter']);
    });
    // another customer, so local ids can't happen to line up
    onHub(fn () => DB::table('customers')->insert(['uid' => 'x', 'phone' => '+919000000000', 'name' => 'Old']));
    pairedPc($this->transport);
    syncPc();

    onHub(function () {
        expect(owed())->toBe(12300)
            ->and(CreditAccount::where('customer_id', customer()->id)->sole())->active->toBeTrue()->limit_paise->toBe(200000);
    });
});

it('never prunes customers or account entries on the PC', function () {
    pairedPc($this->transport);
    approveOnCloud();
    syncPc();
    $bill = creditBillOnPc('9876543210');
    syncPc();

    $this->travel(100)->days();
    onHub(fn () => Artisan::call('sixpocket:hub-prune'));

    onHub(function () use ($bill) {
        expect(Bill::find($bill->id))->toBeNull()->and(owed())->toBe(50000);
    });
});
