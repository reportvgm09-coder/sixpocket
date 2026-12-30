<?php

use App\Counter\CounterException;
use App\Counter\MatchPlayers;
use App\Counter\StartSession;
use App\Counter\StopSession;
use App\Credit\Customers;
use App\Enums\PlayerMode;
use App\Models\Activity;
use App\Models\Club;
use App\Models\PlaySession;
use App\Models\User;

beforeEach(function () {
    $this->club = readyClub();
    $this->staff = User::factory()->staff($this->club)->create();
    $this->arjun = member('9800000011', 'Arjun Rao');
    $this->rohan = member('9800000012', 'Rohan');
    $this->priya = member('9800000013', 'Priya');
});

function game(string $station = 'Pool 2'): PlaySession
{
    return app(StartSession::class)->handle(station($station), test()->staff);
}

function setPlayers(PlaySession $session, array $players): PlaySession
{
    app(MatchPlayers::class)->set($session, $players, test()->staff);

    return $session->fresh();
}

it('keeps two players without teams', function () {
    $session = setPlayers(game(), [$this->arjun->id, $this->rohan->id]);

    expect($session->match_kind)->toBe('members')
        ->and($session->players->pluck('customer_id')->all())->toBe([$this->arjun->id, $this->rohan->id])
        ->and($session->players->pluck('team')->all())->toBe([null, null])
        ->and($session->playersLabel())->toBe('Arjun v Rohan')
        ->and(Activity::where('action', 'session.players')->exists())->toBeTrue();
});

it('makes teams of four, with guests', function () {
    $session = setPlayers(game(), [$this->arjun->id, $this->rohan->id, $this->priya->id, null]);

    expect($session->players->pluck('team')->all())->toBe(['A', 'A', 'B', 'B'])
        ->and($session->playersLabel())->toBe('Arjun & Rohan v Priya & Guest');
});

it('refuses a match that cannot be', function (Closure $players, string $why) {
    $session = game();

    expect(fn () => setPlayers($session, $players->call($this)))->toThrow(CounterException::class, $why)
        ->and($session->fresh()->players)->toBeEmpty();
})->with([
    'one' => [fn () => [$this->arjun->id], 'Pick 2 players, or 4 for teams.'],
    'three' => [fn () => [$this->arjun->id, $this->rohan->id, $this->priya->id], 'Pick 2 players, or 4 for teams.'],
    'five' => [fn () => [$this->arjun->id, null, null, null, null], 'Pick 2 players, or 4 for teams.'],
    'only guests' => [fn () => [null, null], 'At least one player must be a member.'],
    'someone twice' => [fn () => [$this->arjun->id, $this->arjun->id], 'Arjun Rao is picked twice.'],
    'someone who is not a member' => [fn () => [$this->arjun->id, app(Customers::class)->forPhone('9800000019', 'Dev')->id], 'Dev isn’t a member.'],
    'a member of another club' => [function () {
        $other = member('9800000018', 'Zoya', Club::factory()->create());

        return [$this->arjun->id, $other->id];
    }, 'Zoya isn’t a member.'],
]);

it('takes one or two on a PS5 and sets the price', function () {
    $session = game('PS5 1');
    expect($session->currentSegment()->mode)->toBe(PlayerMode::Single);

    $session = setPlayers($session, [$this->arjun->id, null]);
    expect($session->currentSegment()->mode)->toBe(PlayerMode::Double)
        ->and($session->players->pluck('team')->all())->toBe([null, null]);

    $session = setPlayers($session, [$this->arjun->id]);
    expect($session->currentSegment()->mode)->toBe(PlayerMode::Single)
        ->and($session->playersLabel())->toBe('Arjun');

    expect(fn () => setPlayers($session, [$this->arjun->id, null, null, null]))->toThrow(CounterException::class, 'A PS5 takes 1 or 2 players.');
});

it('lets a member play on two tables', function () {
    setPlayers(game(), [$this->arjun->id, $this->rohan->id]);

    expect(setPlayers(game('Pool 1'), [$this->arjun->id, $this->priya->id])->players)->toHaveCount(2);
});

it('changes the players during the game but not after', function () {
    $session = setPlayers(game(), [$this->arjun->id, $this->rohan->id]);
    $session = setPlayers($session, [$this->priya->id, null]);
    expect($session->playersLabel())->toBe('Priya v Guest')->and($session->players)->toHaveCount(2);

    app(StopSession::class)->handle($session, $this->staff);
    expect(fn () => setPlayers($session, [$this->arjun->id, null]))->toThrow(CounterException::class, 'already been stopped');
});

it('says Guest for someone whose details were deleted', function () {
    $session = setPlayers(game(), [$this->arjun->id, $this->rohan->id]);
    $this->rohan->update(['name' => 'Removed', 'phone' => null]);

    expect($session->fresh()->playersLabel())->toBe('Arjun v Guest');
});

it('says what kind of match has no players', function () {
    $session = game();
    expect($session->playersLabel())->toBeNull();

    $session->update(['match_kind' => 'non_members']);
    expect($session->playersLabel())->toBe('Non-members');
});
