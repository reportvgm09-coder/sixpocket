<?php

namespace App\Lights;

use App\Hub\SecretBox;
use App\Models\LightBoard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * A board running Tasmota, called over the club's network. Commands always
 * say ON or OFF, so sending one twice does no harm.
 */
final class TasmotaBoard implements RelayBoard
{
    public function __construct(private SecretBox $box) {}

    public function read(LightBoard $board): array
    {
        $answer = $this->ask($board, 'State');
        $relays = [];
        foreach (LightBoard::RELAYS as $relay) {
            if (isset($answer["POWER{$relay}"])) {
                $relays[$relay] = $answer["POWER{$relay}"] === 'ON';
            }
        }

        return $relays ?: throw self::notABoard();
    }

    public function set(LightBoard $board, int $relay, bool $on): void
    {
        $wanted = $on ? 'ON' : 'OFF';
        $answer = $this->ask($board, "Power{$relay} {$wanted}")["POWER{$relay}"] ?? throw self::notABoard();
        if ($answer !== $wanted) {
            throw new BoardUnreachable("Relay {$relay} didn't switch.");
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function ask(LightBoard $board, string $command): array
    {
        $login = $board->password === null ? [] : ['user' => 'admin', 'password' => $this->password($board)];
        // A space must travel as %20; Tasmota's documentation asks for it.
        $query = http_build_query([...$login, 'cmnd' => $command], '', '&', PHP_QUERY_RFC3986);

        try {
            // Tasmota can refuse commands that don't come from its own page.
            $response = Http::withHeaders(['Referer' => "http://{$board->address}/"])
                ->withoutRedirecting()
                ->connectTimeout((int) config('sixpocket.lights.connect_seconds'))
                ->timeout((int) config('sixpocket.lights.answer_seconds'))
                ->get("http://{$board->address}/cm?{$query}");
        } catch (ConnectionException) {
            throw new BoardUnreachable('No answer.');
        }

        $answer = $response->json();
        if ($response->status() === 401 || (is_array($answer) && isset($answer['WARNING']))) {
            throw new BoardUnreachable('Wrong password.');
        }

        return $response->successful() && is_array($answer) ? $answer : throw self::notABoard();
    }

    private function password(LightBoard $board): string
    {
        try {
            return $this->box->decrypt($board->password);
        } catch (Throwable) {
            throw new BoardUnreachable('Enter the password again.');
        }
    }

    private static function notABoard(): BoardUnreachable
    {
        return new BoardUnreachable("This isn't a relay board.");
    }
}
