<?php

use App\Credit\Customers;
use App\Hub\FullRefresh;
use App\Members\AddCustomer;
use App\Members\EndMembership;
use App\Members\MakeMember;
use App\Members\NewLoginCode;
use App\Members\SetMembership;
use App\Members\SignInMember;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Customer;
use App\Models\MemberLogin;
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

it('takes login codes from the PC to the website, where the newest wins', function () {
    $signIn = fn (string $code) => onCloud(fn () => app(SignInMember::class)->handle(Club::current(), '+919876543210', $code, '10.0.0.1'));
    $made = onHub(fn () => memberHere());
    syncPc();
    expect($signIn($made->newCode))->toBeString();

    $giveNew = fn () => app(NewLoginCode::class)->handle(Club::current(), Customer::where('phone', '+919876543210')->firstOrFail(), User::findOrFail($this->boss->id));
    $new = onCloud($giveNew);
    onHub(fn () => SyncRecorder::resend(Membership::findOrFail($made->id))); // the PC still has the old one
    syncPc();
    expect($signIn($new))->toBeString();

    // staff give another on the PC: it replaces the website's, and signs them out
    $onPc = onHub(fn () => app(NewLoginCode::class)->handle(Club::current(), Customer::where('phone', '+919876543210')->firstOrFail(), User::findOrFail($this->staff->id)));
    expect(onCloud(fn () => MemberLogin::count()))->toBeGreaterThan(0);
    syncPc();
    expect(onCloud(fn () => MemberLogin::count()))->toBe(0)->and($signIn($onPc))->toBeString()
        ->and(onCloud(fn () => Membership::sole()->code_hash))->toBe(onHub(fn () => Membership::sole()->code_hash));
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

it('brings the type down, and never takes it from the PC', function () {
    $membership = onHub(fn () => memberHere());
    onHub(fn () => Membership::findOrFail($membership->id)->update(['type' => Membership::EXCLUSIVE, 'credit' => true]));
    syncPc();
    expect(onCloud(fn () => Membership::sole()))->type->toBe('member')->credit->toBeFalse();

    $set = fn (string $type) => onCloud(fn () => app(SetMembership::class)->handle(
        Club::current(), Customer::where('phone', '+919876543210')->firstOrFail(), User::findOrFail($this->boss->id), $type,
    ));
    $set('exclusive');
    syncPc();
    expect(onHub(fn () => Membership::sole()))->type->toBe('exclusive');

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

it('takes a customer added on the PC to the website, and one added there back', function () {
    $add = fn (string $name, string $phone, int $by) => app(AddCustomer::class)->handle(Club::current(), $name, $phone, true, User::findOrFail($by));
    $added = onHub(fn () => $add('Asha', '9811112222', test()->staff->id));
    onCloud(fn () => $add('Kabir', '9811113333', test()->boss->id));
    syncPc();

    onCloud(function () use ($added) {
        $asha = Customer::where('phone', '+919811112222')->sole();
        expect($asha->name)->toBe('Asha')->and($asha->isMember())->toBeTrue()
            ->and(app(SignInMember::class)->handle(Club::current(), '+919811112222', $added['newCode'], '10.0.0.1'))->toBeString()
            ->and(Activity::where('action', 'customer.added')->get()->map(fn ($a) => $a->data['customer'])->sort()->values()->all())->toBe(['Asha', 'Kabir']);
    });
    expect(onHub(fn () => Customer::where('phone', '+919811113333')->sole()->name))->toBe('Kabir');
});
