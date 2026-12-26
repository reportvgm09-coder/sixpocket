<?php

namespace App\Lights;

use App\Models\LightBoard;

/**
 * Talks to one relay board. Both calls throw when the board doesn't answer
 * with what was asked for.
 */
interface RelayBoard
{
    /**
     * @return array<int, bool> relay => on
     *
     * @throws BoardUnreachable
     */
    public function read(LightBoard $board): array;

    /** @throws BoardUnreachable */
    public function set(LightBoard $board, int $relay, bool $on): void;
}
