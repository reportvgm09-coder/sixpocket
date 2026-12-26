<?php

namespace Tests\Support;

use App\Sms\Sms;
use App\Sms\SmsFailed;

/**
 * An SMS service that remembers the codes it was asked to send.
 */
final class FakeSms implements Sms
{
    public bool $ready = true;

    /** Thrown by the next sends, until cleared. */
    public ?SmsFailed $fails = null;

    /** @var list<array{phone: string, code: string}> */
    public array $sent = [];

    public function ready(): bool
    {
        return $this->ready;
    }

    public function sendCode(string $phone, string $code): void
    {
        if ($this->fails) {
            throw $this->fails;
        }
        $this->sent[] = compact('phone', 'code');
    }

    public function lastCode(): ?string
    {
        return $this->sent === [] ? null : end($this->sent)['code'];
    }
}
