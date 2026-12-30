<?php

use App\Counter\MatchPlayers;
use App\Counter\StartSession;
use App\Models\PlaySession;
use App\Models\SessionPlayer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
    useHubDatabase();
    $this->staff = pairedPc(new InProcessTransport);
    syncPc();
});

it('takes the players to the website, and changes to them', function () {
    onHub(function () {
        member('9800000010', 'Only here'); // so the two sides number customers differently
        $staff = User::findOrFail($this->staff->id);
        $session = app(StartSession::class)->handle(station('Pool 2'), $staff);
        app(MatchPlayers::class)->set($session, [member('9800000011', 'Arjun')->id, member('9800000012', 'Rohan')->id], $staff);
    });
    expect(syncPc()->online)->toBeTrue()
        ->and(onCloud(fn () => PlaySession::sole()->playersLabel()))->toBe('Arjun v Rohan');

    onHub(fn () => app(MatchPlayers::class)->set(PlaySession::sole(), [member('9800000013', 'Priya')->id, null], User::findOrFail($this->staff->id)));
    syncPc();
    expect(onCloud(fn () => PlaySession::sole()->playersLabel()))->toBe('Priya v Guest')
        ->and(onCloud(fn () => SessionPlayer::count()))->toBe(2);
});
