<?php

use App\Booking\OpeningHours;
use App\Models\OpeningHour;
use App\Models\SpecialDay;
use Database\Seeders\ClubSetupSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->club = readyClub();
});

function setHours(int $weekday, ?string $opens, ?string $closes): void
{
    OpeningHour::where('club_id', test()->club->id)->where('weekday', $weekday)->update(
        $opens ? ['opens_at' => $opens, 'closes_at' => $closes, 'closed' => false] : ['closed' => true],
    );
}

it('runs a night past midnight as one business day', function () {
    setHours(Carbon::FRIDAY, '11:00', '02:00');

    $hours = OpeningHours::forDate($this->club, ist('2026-12-11'));

    expect($hours['opens']->format('Y-m-d H:i'))->toBe('2026-12-11 11:00')
        ->and($hours['closes']->format('Y-m-d H:i'))->toBe('2026-12-12 02:00');
});

it('keeps the night in progress as today after midnight', function () {
    setHours(Carbon::FRIDAY, '11:00', '02:00');

    expect(OpeningHours::businessDate($this->club, ist('2026-12-12 00:40'))->toDateString())->toBe('2026-12-11')
        ->and(OpeningHours::businessDate($this->club, ist('2026-12-12 02:10'))->toDateString())->toBe('2026-12-12')
        ->and(OpeningHours::isOpen($this->club, ist('2026-12-12 01:59')))->toBeTrue()
        ->and(OpeningHours::isOpen($this->club, ist('2026-12-12 02:00')))->toBeFalse();
});

it('uses a special day instead of the weekday', function () {
    SpecialDay::create(['club_id' => $this->club->id, 'date' => '2026-12-25', 'closed' => true, 'note' => 'Christmas']);
    SpecialDay::create(['club_id' => $this->club->id, 'date' => '2026-12-31', 'closed' => false, 'opens_at' => '16:00', 'closes_at' => '23:00']);

    $eve = OpeningHours::forDate($this->club, ist('2026-12-31'));

    expect(OpeningHours::forDate($this->club, ist('2026-12-25')))->toBeNull()
        ->and($eve['opens']->format('Y-m-d H:i'))->toBe('2026-12-31 16:00')
        ->and($eve['closes']->format('Y-m-d H:i'))->toBe('2026-12-31 23:00');
});

it('labels when the club opens next', function () {
    expect(OpeningHours::statusLabel($this->club, ist('2026-12-10 09:00')))->toBe('Closed · opens 11 AM')
        ->and(OpeningHours::statusLabel($this->club, ist('2026-12-10 19:42')))->toBe('Open now');

    // Thursday 10 Dec: closed all day. Friday opens at 4 PM.
    setHours(Carbon::THURSDAY, null, null);
    setHours(Carbon::FRIDAY, '16:00', '23:30');
    expect(OpeningHours::statusLabel($this->club, ist('2026-12-10 12:00')))->toBe('Closed · opens tomorrow 4 PM');

    setHours(Carbon::FRIDAY, null, null);
    expect(OpeningHours::statusLabel($this->club, ist('2026-12-10 12:00')))->toBe('Closed · opens Sat 11 AM');
});

it('lists today and the next two business days', function () {
    $dates = OpeningHours::bookableDates($this->club, ist('2026-12-12 00:40'), 3);

    expect(array_map(fn ($d) => $d->toDateString(), $dates))->toBe(['2026-12-11', '2026-12-12', '2026-12-13']);
});

it('seeds 11 AM to 1 AM on every weekday without overwriting', function () {
    expect(OpeningHour::where('club_id', $this->club->id)->count())->toBe(7);
    $monday = OpeningHour::where('club_id', $this->club->id)->where('weekday', Carbon::MONDAY)->first();
    expect(substr($monday->opens_at, 0, 5))->toBe('11:00')
        ->and(substr($monday->closes_at, 0, 5))->toBe('01:00')
        ->and($monday->closed)->toBeFalse();

    setHours(Carbon::MONDAY, '15:00', '23:00');
    $this->seed(ClubSetupSeeder::class);

    expect(OpeningHour::where('club_id', $this->club->id)->count())->toBe(7)
        ->and(substr(OpeningHour::where('club_id', $this->club->id)->where('weekday', Carbon::MONDAY)->value('opens_at'), 0, 5))->toBe('15:00');
});
