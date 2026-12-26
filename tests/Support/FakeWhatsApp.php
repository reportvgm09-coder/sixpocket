<?php

namespace Tests\Support;

use App\WhatsApp\SendFailed;
use App\WhatsApp\Template;
use App\WhatsApp\WhatsApp;

/**
 * A WhatsApp that remembers what it was asked to send.
 */
final class FakeWhatsApp implements WhatsApp
{
    public bool $ready = true;

    /** Thrown by the next sends, until cleared. */
    public ?SendFailed $fails = null;

    /** @var list<array{phone: string, template: Template, reference: ?string, id: string}> */
    public array $sent = [];

    /** @var list<array{to: string, text: string}> */
    public array $replies = [];

    public int $tries = 0;

    /** Runs while a message is on its way, as another process might. */
    public ?\Closure $during = null;

    public function ready(): bool
    {
        return $this->ready;
    }

    public function send(string $phone, Template $template, ?string $reference = null): string
    {
        $this->tries++;
        if ($during = $this->during) {
            $this->during = null;
            $during();
        }
        if ($this->fails) {
            throw $this->fails;
        }
        $id = 'wamid.'.(count($this->sent) + 1);
        $this->sent[] = compact('phone', 'template', 'reference', 'id');

        return $id;
    }

    public function reply(string $to, string $text): void
    {
        $this->replies[] = compact('to', 'text');
    }

    /** @return list<string> the names of the texts sent */
    public function names(): array
    {
        return array_map(fn (array $m) => $m['template']->name, $this->sent);
    }

    /** The code in the last login message. */
    public function lastCode(): ?string
    {
        $codes = array_filter($this->sent, fn (array $m) => $m['template']->name === 'login_code');

        return $codes === [] ? null : end($codes)['template']->body[0];
    }
}
