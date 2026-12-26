<?php

use App\Booking\BookingRules;
use App\Counter\SessionCharges;
use App\Filament\Pages\BookingRules as BookingRulesPage;
use App\Models\Activity;
use App\Models\Club;
use App\Models\SyncChange;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

it('starts with the rules the club has today', function () {
    readyClub();

    expect(BookingRules::current())
        ->windowDays->toBe(3)
        ->staffWindowDays->toBe(30)
        ->durations->toBe([60, 90, 120, 180])
        ->minMinutes->toBe(60)
        ->maxUpcomingPerPhone->toBe(2)
        ->graceMinutes->toBe(15)
        ->walkinHoldMinutes->toBe(60)
        ->billingMinimumMinutes->toBe(30)
        ->stepMinutes->toBe(30);
});

it('lets the owner change the rules, and customers see the new window', function () {
    owner();
    $fourDaysOn = '/api/availability?game=pool&station=any&date=2026-12-14';
    $this->getJson($fourDaysOn)->assertStatus(422);

    Livewire::test(BookingRulesPage::class)
        ->fillForm(['window_days' => 5, 'durations' => ['60', '120'], 'min_minutes' => 60, 'grace_minutes' => 10])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(BookingRules::current())->windowDays->toBe(5)->durations->toBe([60, 120])->graceMinutes->toBe(10);
    $this->getJson($fourDaysOn)->assertOk();
});

it('refuses a shortest booking that no length offers', function () {
    owner();

    Livewire::test(BookingRulesPage::class)
        ->fillForm(['durations' => ['90', '120'], 'min_minutes' => 60])
        ->call('save')
        ->assertHasFormErrors(['min_minutes']);
});

it('refuses rules out of range', function () {
    owner();

    Livewire::test(BookingRulesPage::class)
        ->fillForm(['window_days' => 0, 'staff_window_days' => 90, 'grace_minutes' => -5, 'durations' => []])
        ->call('save')
        ->assertHasFormErrors(['window_days', 'staff_window_days', 'grace_minutes', 'durations']);
});

it('bills a walk-in at the new minimum', function () {
    readyClub()->update(['billing_minimum_minutes' => 60]);

    // a 20-minute walk-in on Pool 1 (₹180 an hour) is charged one hour
    $session = walkInAt(station('Pool 1'), '2026-12-10 19:00');
    $lines = SessionCharges::lines($session, ist('2026-12-10 19:20'));

    expect(array_sum(array_column($lines, 'amount_paise')))->toBe(18000);
});

it('sends changed rules to the club PC and logs the change', function () {
    $owner = owner();
    giveClubAPc();

    Livewire::test(BookingRulesPage::class)->fillForm(['grace_minutes' => 20])->call('save')->assertHasNoFormErrors();

    expect(SyncChange::where('table_name', 'clubs')->exists())->toBeTrue();
    expect(Activity::latest('created_at')->first())
        ->action->toBe('booking_rules.changed')
        ->user_id->toBe($owner->id);
});

it('is the owner\'s page only', function () {
    $this->actingAs(User::factory()->staff(readyClub())->create())
        ->get('/admin/booking-rules')
        ->assertForbidden();
});

it('sets how much a member can owe, in rupees', function () {
    owner();
    Livewire::test(BookingRulesPage::class)->assertFormSet(['credit_limit_rupees' => 2000])
        ->fillForm(['credit_limit_rupees' => 3500])->call('save')->assertHasNoFormErrors();

    expect((int) Club::current()->credit_limit_paise)->toBe(350000);
});
