<?php

use App\Counter\BlockStation;
use App\Lights\KeepLights;
use App\Livewire\Counter;
use App\Models\Activity;
use App\Models\Bill;
use App\Models\Club;
use App\Models\LightBoard;
use App\Models\LightChannel;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->boards = fakeBoards();
    pcState();
    lightsOn(['Snooker 1' => 1, 'PS5 1' => 3]);
});

function floorCards(): Testable
{
    return Livewire::actingAs(test()->staff)->test(Counter::class);
}

function handUntil(string $station): ?Carbon
{
    return LightChannel::where('station_id', station($station)->id)->firstOrFail()->hand_until;
}

test('a table being played on says its light or TV is on', function () {
    walkInAt(station('Snooker 1'), '2026-12-10 14:30');
    app(KeepLights::class)->tick(now());
    floorCards()->assertSeeHtml('</svg>Light on<')->assertDontSeeHtml('</svg>TV on<');

    walkInAt(station('PS5 1'), '2026-12-10 14:30');
    floorCards()->assertSeeHtml('TV switching on');
    app(KeepLights::class)->tick(now());
    floorCards()->assertSeeHtml('</svg>TV on<');
});

test('staff light a free table by hand for 15 minutes', function () {
    app(KeepLights::class)->tick(now());

    $counter = floorCards()->call('lightOn', station('Snooker 1')->id)
        ->assertSee('Light on by hand · off at 3:15 PM');
    expect(handUntil('Snooker 1')->equalTo(now()->addMinutes(15)))->toBeTrue();
    $entry = Activity::where('action', 'light.on')->firstOrFail();
    expect($entry->user_id)->toBe($this->staff->id)->and($entry->subject->name)->toBe('Snooker 1');

    $counter->call('lightOff', station('Snooker 1')->id)->assertDontSee('by hand');
    expect(handUntil('Snooker 1'))->toBeNull()->and(Activity::where('action', 'light.off')->count())->toBe(1);
});

test('a blocked table can be lit for a repair', function () {
    app(BlockStation::class)->handle(station('Snooker 1'), $this->staff, 'New cloth', null);

    floorCards()->call('lightOn', station('Snooker 1')->id)->assertSee(['New cloth', 'Light on by hand']);
    expect(handUntil('Snooker 1'))->not->toBeNull();
});

test('the light of a table being played on is not switched by hand', function () {
    walkInAt(station('Snooker 1'), '2026-12-10 14:30');

    floorCards()->call('lightOn', station('Snooker 1')->id)
        ->assertDispatched('toast', text: 'The light follows the clock while Snooker 1 is being played on.')
        ->call('lightOff', station('Snooker 1')->id);
    expect(handUntil('Snooker 1'))->toBeNull()->and(Activity::where('action', 'like', 'light.%')->count())->toBe(0);
});

test('a silent board warns, and play and billing carry on', function () {
    app(KeepLights::class)->tick(now());
    floorCards()->assertDontSeeHtml("isn't answering");

    $this->boards->down = ['192.168.1.50'];
    for ($i = 0; $i < 25; $i++) {
        $this->travel(1)->seconds();
        app(KeepLights::class)->tick(now());
    }

    $counter = floorCards()->assertSeeHtml("Light isn't answering. Use the bypass switch.")
        ->call('openStart', station('Snooker 1')->id)->call('startNonMembers');
    $this->travel(30)->minutes();
    $bill = Bill::firstOrFail();
    $counter->call('stop', station('Snooker 1')->openSession()->id)
        ->call('openBill', $bill->id)->call('pay', 'cash', 18000);
    expect($bill->fresh()->status)->toBe('paid');
});

test('a lights process that has stopped warns too, never showing an old state', function () {
    walkInAt(station('Snooker 1'), '2026-12-10 14:30');
    app(KeepLights::class)->tick(now());
    $this->travel(21)->seconds();

    floorCards()->assertSeeHtml("Light isn't answering")->assertDontSeeHtml('</svg>Light on<');
});

test('a board just added is given time to answer before the counter warns', function () {
    expect(LightBoard::value('last_answered_at'))->toBeNull();
    floorCards()->assertDontSeeHtml("isn't answering");
    $this->travel(21)->seconds();
    floorCards()->assertSeeHtml("isn't answering");
});

test('a table without a relay looks as it always did', function () {
    floorCards()->call('lightOn', station('Pool 1')->id)
        ->assertDispatched('toast', text: 'Pool 1 has no relay.');

    LightBoard::query()->delete();
    floorCards()->assertSee('Lights off · ready')->assertDontSeeHtml('lightOn(')->assertDontSeeHtml("isn't answering");
});

test("another club's table can't be lit", function () {
    $other = Club::factory()->create()->stations()->create(['game' => 'pool', 'number' => 1, 'name' => 'Pool 1', 'map_x' => 0, 'map_y' => 0, 'map_w' => 1, 'map_h' => 1]);

    floorCards()->call('lightOn', $other->id)->assertNotFound();
});

test("the website's counter shows no lights", function () {
    config(['sixpocket.mode' => 'cloud']);

    floorCards()->assertDontSeeHtml('lightOn(')->call('lightOn', station('Snooker 1')->id);
    expect(handUntil('Snooker 1'))->toBeNull();
});
