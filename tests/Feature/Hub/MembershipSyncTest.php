<?php

use App\Credit\Customers;
use App\Hub\FullRefresh;
use App\Members\EndMembership;
use App\Members\MakeMember;
use App\Members\SetMembership;
use App\Models\Club;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\User;
use App\Sync\SyncRecorder;
use Illuminate\Support\Carbon;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->staff = pairedPc(new InProcessTransport);
    $this->boss = onCloud(fn () => User::factory()->owner(Club::current())->create());
    syncPc();
});

function memberHere(): Membership
{
    return app(MakeMember::class)->handle(
        Club::current(), app(Customers::class)->forPhone('9876543210', 'Ravi'), User::findOrFail(test()->staff->id),
    );
}

function isMemberHere(): bool
{
    return Membership::current(Club::current(), Customer::where('phone', '+919876543210')->firstOrFail()) !== null;
}

function endOnWebsite(): void
{
    onCloud(fn () => app(EndMembership::class)->handle(
        Club::current(), Customer::where('phone', '+919876543210')->firstOrFail(), User::findOrFail(test()->boss->id),
    ));
}

it('takes a member made on the PC to the website, and an ended one back', function () {
    onHub(fn () => memberHere());
    syncPc();
    expect(onCloud(fn () => isMemberHere()))->toBeTrue();

    endOnWebsite();
    syncPc();
    expect(onHub(fn () => isMemberHere()))->toBeFalse();
});

it('does not let the PC reopen one the owner ended', function () {
    $membership = onHub(fn () => memberHere());
    syncPc();
    endOnWebsite();
    onHub(fn () => SyncRecorder::resend(Membership::findOrFail($membership->id))); // the PC still has it open
    syncPc();

    expect(onCloud(fn () => isMemberHere()))->toBeFalse()->and(onHub(fn () => isMemberHere()))->toBeFalse();
});

it('copes with one made on both sides, and ends both', function () {
    onHub(fn () => memberHere());
    onCloud(fn () => memberHere());
    syncPc();
    expect(onCloud(fn () => Membership::count()))->toBe(2)->and(onHub(fn () => Membership::count()))->toBe(2);

    endOnWebsite();
    syncPc();
    expect(onCloud(fn () => isMemberHere()))->toBeFalse()->and(onHub(fn () => isMemberHere()))->toBeFalse();
});

it('gets members through a full refresh', function () {
    onCloud(fn () => memberHere());
    onHub(fn () => app(FullRefresh::class)->run(now()));
    expect(onHub(fn () => isMemberHere()))->toBeTrue();
});

it('only ends one on the website', function () {
    onHub(fn () => memberHere());
    expect(fn () => onHub(fn () => app(EndMembership::class)->handle(Club::current(), Customer::where('phone', '+919876543210')->firstOrFail(), User::findOrFail($this->staff->id))))
        ->toThrow('Only the owner');
});

it('brings the type and credit down, and never takes them from the PC', function () {
    $membership = onHub(fn () => memberHere());
    onHub(fn () => Membership::findOrFail($membership->id)->update(['type' => Membership::EXCLUSIVE, 'credit' => true]));
    syncPc();
    expect(onCloud(fn () => Membership::sole()))->type->toBe('member')->credit->toBeFalse();

    $set = fn (string $type, bool $credit) => onCloud(fn () => app(SetMembership::class)->handle(
        Club::current(), Customer::where('phone', '+919876543210')->firstOrFail(), User::findOrFail($this->boss->id), $type, $credit,
    ));
    $set('exclusive', true);
    syncPc();
    expect(onHub(fn () => Membership::sole()))->type->toBe('exclusive')->credit->toBeTrue();

    // an older copy sent up again changes nothing
    onHub(fn () => SyncRecorder::resend(Membership::findOrFail($membership->id)));
    $set('exclusive', false);
    syncPc();
    expect(onCloud(fn () => Membership::sole()))->type->toBe('exclusive')->credit->toBeFalse();

    onHub(fn () => app(FullRefresh::class)->run(now()));
    expect(onHub(fn () => Membership::sole()))->type->toBe('exclusive')->credit->toBeFalse();
});

it('changes nobody on the PC', function () {
    onHub(fn () => memberHere());
    onHub(fn () => app(FullRefresh::class)->run(now())); // the owner's login reaches the PC
    expect(fn () => onHub(fn () => app(SetMembership::class)->handle(
        Club::current(), Customer::where('phone', '+919876543210')->firstOrFail(), User::findOrFail($this->boss->id), 'exclusive', true,
    )))->toThrow('Only the owner');
});
