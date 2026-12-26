<?php

use App\Booking\BookingRequest;
use App\Credit\RemoveCustomerDetails;
use App\Enums\Game;
use App\Hub\HubTransport;
use App\Hub\PhoneBookings;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Support\DeadTransport;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->transport = new InProcessTransport;
    $this->staff = pairedPc($this->transport);
});

function callerWithoutWhatsApp(): Booking
{
    return onHub(fn () => app(PhoneBookings::class)->create(Club::current(), new BookingRequest(
        game: Game::Pool, stationId: null, mode: null, date: ist('2026-12-10'), startsAt: ist('2026-12-10 18:00'),
        minutes: 60, name: 'Amit', phone: '9800000001', source: 'phone', by: User::findOrFail(test()->staff->id), whatsapp: false,
    ), now()));
}

it('carries "no WhatsApp" to the website, with and without internet', function (bool $offline) {
    app()->instance(HubTransport::class, $offline ? new DeadTransport : $this->transport);
    callerWithoutWhatsApp();
    app()->instance(HubTransport::class, $this->transport);
    syncPc();

    expect(onCloud(fn () => Booking::sole()->whatsapp))->toBeFalse()
        ->and(onHub(fn () => Booking::sole()->whatsapp))->toBeFalse();
})->with([false, true]);

it('takes a deleted name off the PC too', function () {
    syncPc(); // in touch, so the site takes today's bookings
    onCloud(fn () => $this->postJson('/api/bookings', [
        'game' => 'snooker', 'station' => 'any', 'date' => '2026-12-10', 'at' => '2026-12-10 21:00', 'minutes' => 60,
        'phone' => '9876543210', 'name' => 'Ravi',
    ])->assertCreated());
    syncPc();
    expect(onHub(fn () => Booking::sole()->guest_name))->toBe('Ravi');

    onCloud(fn () => app(RemoveCustomerDetails::class)->handle(Customer::sole(), null));
    syncPc();

    expect(onHub(fn () => Booking::sole()->guest_name))->toBeNull();
});
