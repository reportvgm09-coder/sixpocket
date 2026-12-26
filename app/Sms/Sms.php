<?php

namespace App\Sms;

/**
 * The service that carries login codes to a phone.
 */
interface Sms
{
    /** Whether it is set up here. */
    public function ready(): bool;

    /**
     * Sends the registered text with this code in it, once.
     *
     * @param  string  $phone  as stored, +91 and ten digits
     *
     * @throws SmsFailed
     */
    public function sendCode(string $phone, string $code): void;
}
