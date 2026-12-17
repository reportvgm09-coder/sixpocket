<?php

use App\Booking\BookingsOutsideHours;
use App\Booking\OpeningHours;
use App\Filament\Pages\OpeningHours as OpeningHoursPage;
use App\Filament\Resources\SpecialDays\Pages\CreateSpecialDay;
use App\Models\Activity;
use App\Models\Club;
use App\Models\SyncChange;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

// Thursday 10 Dec 2026; the launch club opens 11 AM to 1 AM every day.
beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

it('saves weekday hours, including closing after midnight', function () {
    owner();

    Livewire::test(OpeningHoursPage::class)
        ->set('data.days.4.opens_at', '12:00')->set('data.days.4.closes_at', '02:00')
        ->call('save')
        ->assertHasNoFormErrors();

    $thursday = OpeningHours::forDate(Club::current(), ist('2026-12-10'));
    expect($thursday['opens']->format('Y-m-d H:i'))->toBe('2026-12-10 12:00')
        ->and($thursday['closes']->format('Y-m-d H:i'))->toBe('2026-12-11 02:00');
});

it('closes the club on one weekday', function () {
    owner();

    Livewire::test(OpeningHoursPage::class)->set('data.days.1.closed', true)->call('save')->assertHasNoFormErrors();

    expect(OpeningHours::forDate(Club::current(), ist('2026-12-14')))->toBeNull();
});

it('refuses hours off the half hour, or opening and closing at the same time', function () {
    owner();

    Livewire::test(OpeningHoursPage::class)
        ->set('data.days.4.opens_at', '12:10')->set('data.days.5.opens_at', '11:00')->set('data.days.5.closes_at', '11:00')
        ->call('save')
        ->assertHasFormErrors(['days.4.opens_at', 'days.5.closes_at']);
});

it('lists bookings the new hours leave outside, without cancelling them', function () {
    owner();
    $late = bookingAt(station('Snooker 1'), '2026-12-11 23:30');
    $early = bookingAt(station('Snooker 2'), '2026-12-11 19:00');

    Livewire::test(OpeningHoursPage::class)
        ->set('data.days.5.closes_at', '23:00')
        ->call('save')
        ->assertSee($late->code)
        ->assertDontSee($early->code);

    expect($late->fresh()->status)->toBe('booked')
        ->and(BookingsOutsideHours::for(Club::current(), now())->pluck('id')->all())->toBe([$late->id]);
});

it('sends changed hours to the club PC and logs the change', function () {
    $owner = owner();
    giveClubAPc();

    Livewire::test(OpeningHoursPage::class)->set('data.days.4.opens_at', '12:00')->call('save');

    expect(SyncChange::where('table_name', 'opening_hours')->count())->toBe(1);
    expect(Activity::latest('created_at')->first())->action->toBe('opening_hours.changed')->user_id->toBe($owner->id);
});

it('closes the club on a special day and tells customers why', function () {
    owner();

    Livewire::test(CreateSpecialDay::class)
        ->fillForm(['date' => '2026-12-12', 'closed' => true, 'note' => 'Closed for a private event'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(OpeningHours::forDate(Club::current(), ist('2026-12-12')))->toBeNull();
    $this->getJson('/api/availability?game=pool&station=any&date=2026-12-12')
        ->assertOk()->assertJson(['message' => 'Closed for a private event']);
});

it('gives a special day its own hours', function () {
    owner();

    Livewire::test(CreateSpecialDay::class)
        ->fillForm(['date' => '2026-12-12', 'closed' => false, 'opens_at' => '16:00', 'closes_at' => '23:00'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(OpeningHours::forDate(Club::current(), ist('2026-12-12'))['opens']->format('H:i'))->toBe('16:00');
});

it('refuses a special day in the past', function () {
    owner();

    Livewire::test(CreateSpecialDay::class)
        ->fillForm(['date' => '2026-12-01', 'closed' => true])
        ->call('create')
        ->assertHasFormErrors(['date']);
});
