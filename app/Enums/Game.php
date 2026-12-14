<?php

namespace App\Enums;

enum Game: string
{
    case Snooker = 'snooker';
    case Pool = 'pool';
    case Ps5 = 'ps5';

    public function label(): string
    {
        return match ($this) {
            self::Snooker => 'Snooker',
            self::Pool => 'Pool',
            self::Ps5 => 'PS5',
        };
    }
}
