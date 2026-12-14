<?php

namespace App\Enums;

/** PS5 sessions are priced by how many people are playing. */
enum PlayerMode: string
{
    case Single = 'single';
    case Double = 'double';

    public function label(): string
    {
        return match ($this) {
            self::Single => '1 player',
            self::Double => '2 players',
        };
    }
}
