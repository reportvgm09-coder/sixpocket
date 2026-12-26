<?php

use App\Hub\SecretBox;
use App\Lights\BoardUnreachable;
use App\Lights\RelayBoard;
use App\Lights\TasmotaBoard;
use App\Models\LightBoard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function boardWithPassword(?string $password = 'open sesame&1'): LightBoard
{
    return LightBoard::create([
        'name' => 'Tables board', 'address' => '192.168.1.50',
        'password' => $password === null ? null : app(SecretBox::class)->encrypt($password),
    ]);
}

function boardError(callable $call): string
{
    try {
        $call();
    } catch (BoardUnreachable $e) {
        expect($e->getPrevious())->toBeNull();

        return $e->getMessage();
    }

    return 'no error';
}

test('a relay is switched with an absolute command, the password and the board as referrer', function () {
    Http::fake(['192.168.1.50/*' => Http::response(['POWER3' => 'ON'])]);

    app(RelayBoard::class)->set(boardWithPassword(), 3, true);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

        return $request->method() === 'GET'
            && str_starts_with($request->url(), 'http://192.168.1.50/cm?')
            && $query === ['user' => 'admin', 'password' => 'open sesame&1', 'cmnd' => 'Power3 ON']
            && $request->hasHeader('Referer', 'http://192.168.1.50/');
    });
});

test('without a password neither a user nor a password is sent', function () {
    Http::fake(['*' => Http::response(['POWER1' => 'OFF'])]);

    app(TasmotaBoard::class)->set(boardWithPassword(null), 1, false);

    Http::assertSent(fn (Request $request) => ! str_contains($request->url(), 'user') && ! str_contains($request->url(), 'password')
        && str_contains(rawurldecode($request->url()), 'cmnd=Power1 OFF'));
});

test('a board says which of its relays are on', function () {
    Http::fake(['*' => Http::response(['Time' => '2026-12-10T15:00:00', 'POWER1' => 'ON', 'POWER2' => 'OFF', 'POWER3' => 'OFF', 'POWER4' => 'ON', 'Wifi' => ['AP' => 1]])]);

    expect(app(TasmotaBoard::class)->read(boardWithPassword()))->toBe([1 => true, 2 => false, 3 => false, 4 => true]);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'cmnd=State'));
});

test('anything but the asked-for state is a failure', function (mixed $body, int $status, string $message) {
    Http::fake(['*' => Http::response($body, $status)]);
    $board = boardWithPassword();

    expect(boardError(fn () => app(TasmotaBoard::class)->set($board, 3, true)))->toBe($message)
        ->and(boardError(fn () => app(TasmotaBoard::class)->read($board)))->toBe($message);
})->with([
    'wrong password' => [['WARNING' => 'Need user=<username>&password=<password>'], 200, 'Wrong password.'],
    'refused' => ['', 401, 'Wrong password.'],
    'a router page' => ['<html>Welcome</html>', 200, "This isn't a relay board."],
    'another device' => [['Command' => 'Unknown'], 200, "This isn't a relay board."],
    'an error' => ['', 500, "This isn't a relay board."],
    'a redirect' => ['', 302, "This isn't a relay board."],
]);

test('a relay that did not switch is a failure', function () {
    Http::fake(['*' => Http::response(['POWER3' => 'OFF'])]);

    expect(boardError(fn () => app(TasmotaBoard::class)->set(boardWithPassword(), 3, true)))->toBe("Relay 3 didn't switch.");
});

test('no answer is a failure that never shows the password', function () {
    Http::fake(fn () => throw new ConnectionException('timed out for http://192.168.1.50/cm?password=open%20sesame'));

    expect(boardError(fn () => app(TasmotaBoard::class)->read(boardWithPassword())))->toBe('No answer.');
});

test('a password that cannot be unlocked asks for it again', function () {
    Http::fake();
    $board = boardWithPassword();
    $board->update(['password' => 'garbage']);

    expect(boardError(fn () => app(TasmotaBoard::class)->read($board)))->toBe('Enter the password again.');
    Http::assertNothingSent();
});
