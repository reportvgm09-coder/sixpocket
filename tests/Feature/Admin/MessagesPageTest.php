<?php

use App\Filament\Pages\Messages;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Message;
use App\Models\User;
use App\WhatsApp\SendFailed;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 12:00'));
    $this->club = readyClub();
    $this->wa = fakeWhatsApp();
    owner();
});

function aMessage(string $kind, string $status = 'sent', array $with = []): Message
{
    $booking = $with['booking'] ?? bookingAt(station('Snooker 1'), '2026-12-10 20:00');
    unset($with['booking']);

    return Message::forceCreate($with + ['club_id' => $booking->club_id, 'booking_id' => $booking->id, 'kind' => $kind, 'status' => $status, 'sent_at' => now()]);
}

function since(string $kind): ?string
{
    return Club::current()->{"wa_{$kind}_since"}?->format('H:i');
}

it('is for the owner only', function () {
    $this->actingAs(User::factory()->staff($this->club)->create());
    Livewire::test(Messages::class)->assertForbidden();
});

it('switches each message on from now, and keeps the time of one already on', function () {
    Livewire::test(Messages::class)
        ->fillForm(['booked' => true, 'reminder' => false, 'changed' => false, 'cancelled' => true])->call('save')->assertHasNoFormErrors();
    expect([since('booked'), since('reminder'), since('cancelled')])->toBe(['12:00', null, '12:00'])
        ->and(Activity::where('action', 'messages.changed')->count())->toBe(1);

    $this->travel(1)->hours();
    Livewire::test(Messages::class)->assertFormSet(['booked' => true, 'reminder' => false])
        ->fillForm(['reminder' => true, 'cancelled' => false])->call('save');
    expect([since('booked'), since('reminder'), since('cancelled')])->toBe(['12:00', '13:00', null]);
});

it('says so when WhatsApp is not set up, and changes nothing', function () {
    $this->club->update(['wa_booked_since' => now()]);
    $this->wa->ready = false;
    Livewire::test(Messages::class)->assertSee('WhatsApp isn’t set up yet')
        ->assertFormFieldIsDisabled('booked')->assertActionDisabled('test')
        ->set('data.booked', false)->set('data.reminder', true)->call('save');
    expect(since('booked'))->toBe('12:00')->and(since('reminder'))->toBeNull();
});

it('sends a test message, and explains one that fails', function () {
    Livewire::test(Messages::class)->callAction('test', ['phone' => '98765 43210'])->assertNotified('Test message sent');
    expect($this->wa->names())->toBe(['booking_confirmed'])->and($this->wa->sent[0]['phone'])->toBe('+919876543210')
        ->and(Message::sole()->kind)->toBe('test')->and(Message::sole()->wa_id)->toBe('wamid.1');

    Livewire::test(Messages::class)->callAction('test', ['phone' => '123'])->assertHasActionErrors(['phone']);

    $this->wa->fails = new SendFailed("This number can't get WhatsApp messages.", SendFailed::NEVER);
    Livewire::test(Messages::class)->callAction('test', ['phone' => '98765 43210'])
        ->assertNotified("This number can't get WhatsApp messages.")
        ->assertSeeText("This number can't get WhatsApp messages.")->assertDontSee('Nothing has failed');
    expect(Message::where('status', 'failed')->count())->toBe(1);
});

it('allows ten tests an hour', function () {
    foreach (range(1, 11) as $n) {
        Livewire::test(Messages::class)->callAction('test', ['phone' => '98765 43210']);
    }
    expect($this->wa->sent)->toHaveCount(10);
});

it('counts this month’s messages by kind', function () {
    aMessage('booked');
    aMessage('booked', 'read');
    aMessage('booked', 'failed');
    aMessage('booked', 'skipped');
    aMessage('reminder', 'delivered');
    aMessage('booked', 'sent', ['created_at' => ist('2026-11-30 23:00')]);

    expect(Livewire::test(Messages::class)->instance()->counts())->toMatchArray(['booked' => 2, 'reminder' => 1, 'changed' => 0, 'cancelled' => 0, 'test' => 0]);
});

it('lists the last 20 that failed, with why, and never a secret', function () {
    config(['services.whatsapp.token' => 'EAAq7zsecret', 'services.whatsapp.app_secret' => 'q7zsecret-app', 'services.whatsapp.verify_token' => 'q7zsecret-verify']);
    foreach (range(1, 21) as $n) {
        aMessage('booked', 'failed', ['reason' => "Reason-{$n}.", 'sent_at' => now()->addMinutes($n)]);
    }
    Livewire::test(Messages::class)->assertSee('Reason-21.')->assertSee('Reason-2.')->assertDontSee('Reason-1.')
        ->assertDontSee('q7zsecret');
});

it('shows a booking’s messages on its page', function () {
    $booking = bookingAt(station('Snooker 1'), '2026-12-10 20:00');
    Livewire::test(ViewBooking::class, ['record' => $booking->id])->assertSee('No messages');
    aMessage('booked', 'read', ['booking' => $booking]);
    aMessage('reminder', 'failed', ['booking' => $booking, 'reason' => 'Why not.']);
    aMessage('changed', 'skipped', ['booking' => $booking]);

    Livewire::test(ViewBooking::class, ['record' => $booking->id])
        ->assertSeeInOrder(['Booked', 'Read', 'Reminder', 'Failed', 'Why not.'])->assertDontSee('skipped');
});

it('tells the owner whether a cancelled customer will hear of it', function () {
    $this->wa = messagesOn();
    $told = bookingAt(station('Snooker 1'), '2026-12-10 20:00');
    aMessage('booked', 'sent', ['booking' => $told]);
    $untold = bookingAt(station('Pool 1'), '2026-12-10 20:00', phone: '+919800000002');
    $untold->customer->update(['messages_stopped_at' => now()]);

    expect(BookingResource::cancelNote($told->fresh()))->toContain('get a WhatsApp message')
        ->and(BookingResource::cancelNote($untold->fresh()))->toContain('isn’t told automatically');
    $this->wa->ready = false;
    expect(BookingResource::cancelNote($told->fresh()))->toContain('isn’t told automatically');
});

it('shows on a customer’s page that they stopped messages', function () {
    $customer = bookingAt(station('Snooker 1'), '2026-12-10 20:00')->customer;
    Livewire::test(ViewCustomer::class, ['record' => $customer->id])->assertDontSee('Messages stopped');
    $customer->update(['messages_stopped_at' => now()]);
    Livewire::test(ViewCustomer::class, ['record' => $customer->id])->assertSee('Messages stopped');
});
