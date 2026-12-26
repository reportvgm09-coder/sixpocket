<?php

use App\Counter\MoveBooking;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Customer;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 12:00'));
    useHubDatabase();
    $this->staff = pairedPc(new InProcessTransport);
    $this->wa = onCloud(fn () => messagesOn());
    syncPc();
});

it('tells a customer what the club PC did, once it reaches the website', function () {
    $id = onHub(fn () => bookingAt(station('Snooker 1'), '2026-12-10 20:00')->id);
    onCloud(fn () => sendMessages());
    expect($this->wa->sent)->toBe([]);

    syncPc();
    onCloud(fn () => sendMessages());
    expect($this->wa->names())->toBe(['booking_confirmed']);

    onHub(fn () => app(MoveBooking::class)->handle(Booking::findOrFail($id), station('Snooker 2'), User::findOrFail($this->staff->id), now()));
    syncPc();
    $this->travel(1)->minutes();
    onCloud(fn () => sendMessages());
    expect($this->wa->sent[1]['template']->body[1])->toBe('Snooker 2');
});

it('sends nothing from the club PC', function () {
    onHub(function () {
        bookingAt(station('Snooker 1'), '2026-12-10 20:00');
        $this->artisan('messages:send')->assertSuccessful();
        expect(Message::count())->toBe(0);
    });
    expect($this->wa->tries)->toBe(0);
});

it('lets the PC know messages are on, but keeps who stopped them on the website', function () {
    expect(onHub(fn () => Club::current()->messagesOn()))->toBeTrue();

    onCloud(function () {
        $customer = bookingAt(station('Snooker 1'), '2026-12-10 20:00')->customer;
        $customer->update(['messages_stopped_at' => now(), 'whatsapp_user_id' => 'IN.123']);
    });
    syncPc();
    onHub(function () {
        $row = DB::table('customers')->where('phone', '+919800000001')->first();
        expect($row->messages_stopped_at)->toBeNull()->and($row->whatsapp_user_id)->toBeNull();
        Customer::where('phone', '+919800000001')->sole()->update(['name' => 'Amit S']);
    });
    syncPc();
    expect(onCloud(fn () => Customer::where('phone', '+919800000001')->sole()->messages_stopped_at))->not->toBeNull();
});
