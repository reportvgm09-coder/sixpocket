<?php

namespace App\Enums;

use App\Support\Mode;

enum Role: string
{
    case Owner = 'owner';
    case Staff = 'staff';

    /**
     * Where someone with this role lands after signing in.
     */
    public function homePath(): string
    {
        return match ($this) {
            // the owner pages live on the website; on the club PC the owner works the counter
            self::Owner => Mode::isHub() ? '/counter' : '/admin',
            self::Staff => '/counter',
        };
    }
}
