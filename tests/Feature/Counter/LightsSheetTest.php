<?php

use App\Hub\SecretBox;
use App\Livewire\Counter;
use App\Models\LightBoard;
use App\Models\LightChannel;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    $this->club = readyClub();
    $this->owner = User::factory()->owner($this->club)->create();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->boards = fakeBoards();
    pcState();
});

/** The Lights sheet, open for the given login. */
function lightsSheet(User $user): Testable
{
    return Livewire::actingAs($user)->test(Counter::class)->call('openLights');
}

function relayOf(string $station): ?int
{
    return LightChannel::where('station_id', station($station)->id)->value('relay');
}

test('the owner adds a board and gives stations their relays', function () {
    $sheet = lightsSheet($this->owner)
        ->set('boardForm.name', 'Tables board')->set('boardForm.address', ' 192.168.1.50 ')->set('boardForm.password', 'open sesame')
        ->call('saveBoard')
        ->assertDispatched('toast', kind: 'ok')
        ->assertSee(['Tables board', '192.168.1.50'])
        ->assertDontSee('open sesame')
        ->assertSet('boardForm.password', '');

    $board = LightBoard::firstOrFail();
    expect($board->address)->toBe('192.168.1.50')
        ->and($board->password)->not->toContain('open sesame')
        ->and(app(SecretBox::class)->decrypt($board->password))->toBe('open sesame');

    $sheet->assertSee('may blink at power-up')
        ->call('assignRelay', station('Snooker 1')->id, "{$board->id}:1")
        ->call('assignRelay', station('Pool 2')->id, "{$board->id}:2");
    expect(relayOf('Snooker 1'))->toBe(1)->and(relayOf('Pool 2'))->toBe(2);

    $sheet->call('assignRelay', station('Snooker 1')->id, "{$board->id}:3");
    expect(relayOf('Snooker 1'))->toBe(3)->and(LightChannel::count())->toBe(2);

    $sheet->call('assignRelay', station('Snooker 1')->id, '');
    expect(relayOf('Snooker 1'))->toBeNull();
});

test('editing a board keeps its password unless a new one is typed, and asks it again', function () {
    $board = lightsOn(['Pool 1' => 4]);
    $board->update(['password' => app(SecretBox::class)->encrypt('old one'), 'last_error' => 'Wrong password.', 'checked_at' => now()]);
    LightChannel::query()->update(['is_on' => false]);

    $sheet = lightsSheet($this->owner)->assertSee('Wrong password.')
        ->call('editBoard', $board->id)
        ->assertSet('boardForm.address', '192.168.1.50')->assertSet('boardForm.password', '')
        ->set('boardForm.address', '192.168.1.60')->call('saveBoard');
    $board->refresh();
    expect($board->address)->toBe('192.168.1.60')->and(app(SecretBox::class)->decrypt($board->password))->toBe('old one')
        ->and($board->last_error)->toBeNull()->and($board->checked_at)->toBeNull()
        ->and(LightChannel::firstOrFail()->is_on)->toBeNull();

    $sheet->call('editBoard', $board->id)->set('boardForm.password', 'new one')->call('saveBoard');
    expect(app(SecretBox::class)->decrypt($board->fresh()->password))->toBe('new one')->and(LightBoard::count())->toBe(1);
});

test("only an address on the club's own network is taken", function (string $address) {
    lightsSheet($this->owner)
        ->set('boardForm.name', 'Tables board')->set('boardForm.address', $address)->call('saveBoard')
        ->assertDispatched('toast', text: "Use the board's address on the club's network, like 192.168.1.50.");

    expect(LightBoard::count())->toBe(0);
})->with(['8.8.8.8', '127.0.0.1', '169.254.1.1', '172.32.0.1', 'example.com', '192.168.1.50/x', '192.168.1.50@8.8.8.8', '192.168.1.500', '192.168.1.50:99999', '']);

test('private addresses are taken, with a port if need be', function (string $address) {
    lightsSheet($this->owner)->set('boardForm.name', 'Board')->set('boardForm.address', $address)->call('saveBoard');

    expect(LightBoard::value('address'))->toBe($address);
})->with(['10.0.0.5', '172.16.4.4', '172.31.4.4', '192.168.0.9:8080']);

test('a board needs a name and an address of its own', function () {
    lightsOn([]);

    lightsSheet($this->owner)
        ->set('boardForm.address', '192.168.1.51')->call('saveBoard')
        ->assertDispatched('toast', text: 'Give the board a name.')
        ->set('boardForm.name', 'TV board')->set('boardForm.address', '192.168.1.50')->call('saveBoard')
        ->assertDispatched('toast', text: 'Tables board already has that address.');
    expect(LightBoard::count())->toBe(1);
});

test('a relay serves one station', function () {
    $board = lightsOn(['Snooker 1' => 1]);

    lightsSheet($this->owner)->call('assignRelay', station('Pool 1')->id, "{$board->id}:1")
        ->assertDispatched('toast', text: 'Relay 1 is already used by Snooker 1.')
        ->call('assignRelay', station('Pool 1')->id, "{$board->id}:9")
        ->call('assignRelay', station('Pool 1')->id, '999:1');
    expect(relayOf('Pool 1'))->toBeNull();
});

test('a relay is not taken from a table being played on', function () {
    $board = lightsOn(['Snooker 1' => 1]);
    walkInAt(station('Snooker 1'), '2026-12-10 14:30');

    lightsSheet($this->owner)
        ->call('assignRelay', station('Snooker 1')->id, "{$board->id}:3")
        ->assertDispatched('toast', text: 'Stop Snooker 1 first.')
        ->call('assignRelay', station('Snooker 1')->id, '')
        ->call('removeBoard', $board->id);
    expect(relayOf('Snooker 1'))->toBe(1)->and(LightBoard::count())->toBe(1);
});

test('a relay that is still on is not let go of', function () {
    $board = lightsOn(['Snooker 1' => 1]);
    LightChannel::query()->update(['is_on' => true, 'hand_until' => now()->addMinutes(5)]);

    lightsSheet($this->owner)->call('removeBoard', $board->id)
        ->assertDispatched('toast', text: "Turn off Snooker 1's light first.");
    expect(LightBoard::count())->toBe(1);

    LightChannel::query()->update(['is_on' => false, 'hand_until' => null]);
    lightsSheet($this->owner)->call('removeBoard', $board->id);
    expect(LightBoard::count())->toBe(0)->and(LightChannel::count())->toBe(0);
});

test('Test switches a relay on for 3 seconds, but not during a game', function () {
    lightsOn(['Snooker 1' => 1, 'Pool 1' => 4]);
    walkInAt(station('Pool 1'), '2026-12-10 14:30');

    lightsSheet($this->owner)
        ->call('testLight', station('Snooker 1')->id)
        ->call('testLight', station('Pool 1')->id)
        ->assertDispatched('toast', text: 'Pool 1 is being played on.')
        ->call('testLight', station('PS5 1')->id)
        ->assertDispatched('toast', text: 'Choose a relay for PS5 1 first.');

    expect(LightChannel::where('station_id', station('Snooker 1')->id)->first()->test_until->equalTo(now()->addSeconds(3)))->toBeTrue()
        ->and(LightChannel::where('station_id', station('Pool 1')->id)->first()->test_until)->toBeNull();
});

test('staff see the boards but change nothing', function () {
    $board = lightsOn(['Snooker 1' => 1]);

    lightsSheet($this->staff)->assertSee(['Tables board', 'Snooker 1'])->assertDontSee(['Add a board', 'Remove']);

    foreach ([['saveBoard'], ['editBoard', $board->id], ['removeBoard', $board->id], ['assignRelay', station('Pool 1')->id, "{$board->id}:4"], ['testLight', station('Snooker 1')->id]] as $call) {
        lightsSheet($this->staff)->call(...$call)->assertForbidden();
    }
    expect(LightBoard::count())->toBe(1)->and(LightChannel::count())->toBe(1)->and(LightChannel::first()->test_until)->toBeNull();
});

test("the website's counter has no lights", function () {
    config(['sixpocket.mode' => 'cloud']);

    lightsSheet($this->owner)->assertDontSee('Lights and TVs')->assertSet('sheet', null)
        ->set('boardForm.name', 'Board')->set('boardForm.address', '192.168.1.50')->call('saveBoard');
    expect(LightBoard::count())->toBe(0);
});
