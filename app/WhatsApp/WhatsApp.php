<?php

namespace App\WhatsApp;

/**
 * The club's WhatsApp number, as the website uses it.
 */
interface WhatsApp
{
    /** Whether this copy of the site is set up to send. */
    public function ready(): bool;

    /**
     * @param  string  $phone  a number as stored, +919876543210
     * @param  ?string  $reference  comes back with every report about this message
     * @return string WhatsApp's own id for the message
     *
     * @throws SendFailed
     */
    public function send(string $phone, Template $template, ?string $reference = null): string;

    /**
     * Plain text, which WhatsApp allows only to someone who wrote first.
     *
     * @param  string  $to  who wrote, as WhatsApp named them
     *
     * @throws SendFailed
     */
    public function reply(string $to, string $text): void;
}
