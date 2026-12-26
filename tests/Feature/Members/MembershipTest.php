<?php

use App\Counter\CounterException;
use App\Credit\Customers;
use App\Credit\RemoveCustomerDetails;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Members\EndMembership;
use App\Members\MakeMember;
use App\Models\Activity;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Customer;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->boss = User::factory()->owner($this->club)->create();
    $this->ravi = app(Customers::class)->forPhone('9876543210', 'Ravi');
});

function memberNow(Customer $customer, ?User $by = null, ?string $name = null): Membership
{
    return app(MakeMember::class)->handle(Club::current(), $customer, $by ?? test()->staff, $name);
}

it('lets staff make a member, once', function () {
    $first = memberNow($this->ravi);
    $again = memberNow($this->ravi);

    expect($again->id)->toBe($first->id)
        ->and(Membership::current($this->club, $this->ravi)->added_by)->toBe($this->staff->id)
        ->and(Activity::where('action', 'member.added')->sole()->subjectLabel())->toBe('Ravi');
});

it('needs a number and a name', function () {
    $unnamed = app(Customers::class)->forPhone('9800000009');
    expect(fn () => memberNow($unnamed))->toThrow(CounterException::class, 'Enter their name first.');
    expect(fn () => memberNow($unnamed, name: 'M'))->toThrow(CounterException::class, '2 to 40');
    memberNow($unnamed, name: ' Meera  Shah ');
    expect($unnamed->fresh()->name)->toBe('Meera Shah');

    $this->ravi->update(['phone' => null]);
    expect(fn () => memberNow($this->ravi))->toThrow(CounterException::class, 'mobile number');
});

it('lets only the owner end one, and a member made again starts fresh', function () {
    $first = memberNow($this->ravi);
    expect(fn () => app(EndMembership::class)->handle($this->club, $this->ravi, $this->staff))->toThrow(CounterException::class)
        ->and(Membership::current($this->club, $this->ravi))->not->toBeNull();

    app(EndMembership::class)->handle($this->club, $this->ravi, $this->boss);
    expect(Membership::current($this->club, $this->ravi))->toBeNull()
        ->and($first->fresh()->ended_by)->toBe($this->boss->id)
        ->and(Activity::where('action', 'member.ended')->count())->toBe(1)
        ->and(memberNow($this->ravi)->id)->not->toBe($first->id);
});

it('ends the membership when their details are removed', function () {
    memberNow($this->ravi);
    app(RemoveCustomerDetails::class)->handle($this->ravi, $this->boss);

    expect(Membership::sole()->ended_at)->not->toBeNull();
});

it('never renames a member because of what a guest typed', function () {
    memberNow($this->ravi);
    $this->postJson('/api/bookings', [
        'game' => 'snooker', 'station' => 'any', 'date' => '2026-12-10', 'at' => '2026-12-10 21:00', 'minutes' => 60,
        'phone' => '9876543210', 'name' => 'Someone Else',
    ])->assertCreated();

    expect($this->ravi->fresh()->name)->toBe('Ravi')->and(Booking::sole()->customerName())->toBe('Someone Else');
});

it('is made and ended in the owner pages', function () {
    $this->actingAs($this->boss);
    $page = Livewire::test(ViewCustomer::class, ['record' => $this->ravi->id])
        ->assertActionHidden('endMembership')
        ->callAction('makeMember', ['name' => 'Ravi Kumar'])
        ->assertSee('Member since 10 Dec 2026');
    expect($this->ravi->fresh()->name)->toBe('Ravi Kumar');
    $other = app(Customers::class)->forPhone('9800000002', 'Meera');
    Livewire::test(ListCustomers::class)->filterTable('members')
        ->assertCanSeeTableRecords([$this->ravi])->assertCanNotSeeTableRecords([$other]);

    $page->callAction('endMembership')->assertActionVisible('makeMember');
    expect(Membership::current($this->club, $this->ravi))->toBeNull();
});
