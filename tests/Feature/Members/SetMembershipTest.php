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

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->boss = User::factory()->owner($this->club)->create();
    $this->ravi = app(Customers::class)->forPhone('9876543210', 'Ravi');
});

function setMembership(string $type, ?User $by = null): void
{
    app(SetMembership::class)->handle(test()->club, test()->ravi, $by ?? test()->boss, $type);
}

it('starts everyone as a member with an account', function () {
    app(MakeMember::class)->handle($this->club, $this->ravi, $this->staff);

    expect(Membership::sole())->type->toBe('member')->label()->toBe('Member')
        ->and($this->ravi->fresh()->isMember($this->club->id))->toBeTrue()
        ->and($this->ravi->fresh()->memberLabel($this->club->id))->toBe('Member')
        ->and((int) $this->club->fresh()->credit_limit_paise)->toBe(200000);
});

it('lets the owner change the type, once in the log', function () {
    app(MakeMember::class)->handle($this->club, $this->ravi, $this->staff);
    setMembership('exclusive');
    setMembership('exclusive');

    expect($this->ravi->fresh())->memberLabel()->toBe('Exclusive')
        ->and(Activity::where('action', 'member.changed')->sole()->details())->toBe('customer: Ravi · type: Exclusive');

    setMembership('member');
    expect($this->ravi->fresh())->memberLabel()->toBe('Member');
});

it('changes both copies when a member was made on each side', function () {
    Membership::create(['club_id' => $this->club->id, 'customer_id' => $this->ravi->id]);
    Membership::create(['club_id' => $this->club->id, 'customer_id' => $this->ravi->id]);
    setMembership('exclusive');
    setMembership('member');

    expect($this->ravi->fresh())->memberLabel()->toBe('Member');
});

it('refuses staff, a guest and an unknown type', function () {
    expect(fn () => setMembership('exclusive'))->toThrow(CounterException::class, 'Make them a member first.');
    app(MakeMember::class)->handle($this->club, $this->ravi, $this->staff);
    expect(fn () => setMembership('exclusive', $this->staff))->toThrow(CounterException::class, 'Only the owner')
        ->and(fn () => setMembership('gold'))->toThrow(CounterException::class)
        ->and(Membership::sole())->type->toBe('member');
});

it('keeps them signed in and their balance the same', function () {
    $this->ravi = signInMember('9876543210', 'Ravi');
    letPlayOnCredit($this->ravi);
    $bill = app(OpenCafeBill::class)->handle($this->club, $this->staff);
    app(AddMenuItem::class)->handle($bill, menuItem($this->club, 'Platter', 500), $this->staff);
    app(SetBillCustomer::class)->handle($bill, '9876543210', null, $this->staff);
    app(PayBill::class)->handle($bill->fresh(), ['credit' => 50000], $this->staff);

    setMembership('exclusive');
    expect(Balance::of($this->club, $this->ravi))->toBe(50000);
    $this->get(route('member.account'))->assertOk()->assertSee('Exclusive member')->assertSee('₹500');
});
