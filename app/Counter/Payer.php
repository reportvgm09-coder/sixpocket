<?php

namespace App\Counter;

/** One player who pays: on their account, or now. */
final readonly class Payer
{
    public function __construct(public string $playerId, public bool $onAccount) {}
}
