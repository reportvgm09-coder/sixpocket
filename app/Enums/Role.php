<?php

namespace App\Enums;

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
            self::Owner => '/admin',
            self::Staff => '/counter',
        };
    }
}
