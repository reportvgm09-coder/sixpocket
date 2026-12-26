<?php

namespace Tests\Support;

use App\Lights\BoardUnreachable;
use App\Lights\RelayBoard;
use App\Models\LightBoard;

/**
 * Relay boards that remember what they were told, by address.
 */
final class FakeRelayBoards implements RelayBoard
{
    /** @var array<string, array<int, bool>> address => relay => on */
    public array $relays = [];

    /** @var list<string> addresses that don't answer */
    public array $down = [];

    /** @var list<array{string, int, bool}> address, relay, on */
    public array $sent = [];

    /** @var list<string> addresses called, in order, answered or not */
    public array $called = [];

    public function read(LightBoard $board): array
    {
        $this->call($board);

        return ($this->relays[$board->address] ?? []) + [1 => false, 2 => false, 3 => false, 4 => false];
    }

    public function set(LightBoard $board, int $relay, bool $on): void
    {
        $this->call($board);
        $this->sent[] = [$board->address, $relay, $on];
        $this->relays[$board->address][$relay] = $on;
    }

    private function call(LightBoard $board): void
    {
        $this->called[] = $board->address;
        if (in_array($board->address, $this->down, true)) {
            throw new BoardUnreachable('No answer.');
        }
    }
}
