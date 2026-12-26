<?php

use App\Counter\AddMenuItem;
use App\Counter\CounterException;
use App\Counter\OpenCafeBill;
use App\Counter\PayBill;
use App\Counter\SetBillCustomer;
use App\Credit\Balance;
use App\Credit\Customers;
use App\Members\MakeMember;
use App\Members\SetMembership;
use App\Models\Activity;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->boss = User::factory()->owner($this->club)->create();
    $this->ravi = app(Customers::class)->forPhone('9876543210', 'Ravi');
});

function setMembership(string $type, bool $credit, ?User $by = null): void
{
    app(SetMembership::class)->handle(test()->club, test()->ravi, $by ?? test()->boss, $type, $credit);
}

it('starts everyone as a member without credit', function () {
    app(MakeMember::class)->handle($this->club, $this->ravi, $this->staff);

    expect(Membership::sole())->type->toBe('member')->credit->toBeFalse()->label()->toBe('Member')
        ->and($this->ravi->fresh()->memberLabel($this->club->id))->toBe('Member')
        ->and((int) $this->club->fresh()->credit_limit_paise)->toBe(200000);
});

it('lets the owner change the type and credit, once in the log', function () {
    app(MakeMember::class)->handle($this->club, $this->ravi, $this->staff);
    setMembership('exclusive', true);
    setMembership('exclusive', true);

    expect($this->ravi->fresh())->memberLabel()->toBe('Exclusive')->hasCredit()->toBeTrue()
        ->and(Activity::where('action', 'member.changed')->sole()->details())->toBe('customer: Ravi · type: Exclusive · credit: yes');

    setMembership('member', false);
    expect($this->ravi->fresh())->memberLabel()->toBe('Member')->hasCredit()->toBeFalse();
});

it('changes both copies when a member was made on each side', function () {
    Membership::create(['club_id' => $this->club->id, 'customer_id' => $this->ravi->id]);
    Membership::create(['club_id' => $this->club->id, 'customer_id' => $this->ravi->id]);
    setMembership('exclusive', true);
    setMembership('member', false);

    expect($this->ravi->fresh())->memberLabel()->toBe('Member')->hasCredit()->toBeFalse();
});

it('refuses staff, a guest and an unknown type', function () {
    expect(fn () => setMembership('exclusive', true))->toThrow(CounterException::class, 'Make them a member first.');
    app(MakeMember::class)->handle($this->club, $this->ravi, $this->staff);
    expect(fn () => setMembership('exclusive', true, $this->staff))->toThrow(CounterException::class, 'Only the owner')
        ->and(fn () => setMembership('gold', true))->toThrow(CounterException::class)
        ->and(Membership::sole())->type->toBe('member')->credit->toBeFalse();
});

it('keeps them signed in and their balance the same', function () {
    $this->ravi = signInMember('9876543210', 'Ravi');
    letPlayOnCredit($this->ravi);
    $bill = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    app(AddMenuItem::class)->handle($bill, menuItem($this->club, 'Platter', 500), $this->staff);
    app(SetBillCustomer::class)->handle($bill, '9876543210', null, $this->staff);
    app(PayBill::class)->handle($bill->fresh(), ['credit' => 50000], $this->staff);

    setMembership('exclusive', false);
    expect(Balance::of($this->club, $this->ravi))->toBe(50000);
    $this->get(route('member.account'))->assertOk()->assertSee('Exclusive member')->assertSee('₹500');
});

it('carries credit over from the old accounts, for members only', function () {
    $migration = require database_path('migrations/2026_12_27_000005_add_type_and_credit_to_memberships.php');
    $guest = app(Customers::class)->forPhone('9800000002', 'Meera');
    $ended = app(Customers::class)->forPhone('9800000003', 'Asha');
    app(MakeMember::class)->handle($this->club, $this->ravi, $this->staff);
    app(MakeMember::class)->handle($this->club, $ended, $this->staff)->update(['ended_at' => now()]);
    $migration->down();
    foreach ([$this->ravi, $guest, $ended] as $customer) {
        DB::table('credit_accounts')->insert(['club_id' => $this->club->id, 'customer_id' => $customer->id, 'active' => true, 'limit_paise' => 100000]);
    }
    $migration->up();

    expect($this->ravi->fresh()->hasCredit())->toBeTrue()
        ->and($guest->fresh()->hasCredit())->toBeFalse()
        ->and($ended->fresh()->hasCredit())->toBeFalse()
        ->and(Schema::hasTable('credit_accounts'))->toBeFalse();
});
