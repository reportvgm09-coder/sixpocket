<?php

namespace App\WhatsApp;

/**
 * One of the texts Meta approved, with its values. The texts themselves are
 * kept at Meta and in docs/whatsapp-setup.md: change them together.
 */
final readonly class Template
{
    public ?string $header;

    /** @var list<string> */
    public array $body;

    /**
     * @param  list<string>  $body
     */
    private function __construct(public string $name, ?string $header, array $body, public ?string $button)
    {
        $this->header = $header === null ? null : self::line($header);
        $this->body = array_map(self::line(...), $body);
    }

    public static function loginCode(string $code): self
    {
        return new self('login_code', null, [$code], $code);
    }

    /** @param  string  $link  the booking's page, after /b/ */
    public static function confirmed(string $name, string $code, string $table, string $when, string $price, int $holdMinutes, string $link): self
    {
        return new self('booking_confirmed', $code, [$name, $table, $when, $price, (string) $holdMinutes], $link);
    }

    public static function reminder(string $name, string $start, string $table, string $when, string $link): self
    {
        return new self('booking_reminder', $start, [$name, $table, $when], $link);
    }

    public static function changed(string $name, string $code, string $table, string $when, string $link): self
    {
        return new self('booking_changed', $code, [$name, $table, $when], $link);
    }

    public static function cancelled(string $name, string $code, string $table, string $when): self
    {
        return new self('booking_cancelled', $code, [$name, $table, $when], null);
    }

    /**
     * @return array<string, mixed> as the Cloud API takes it
     */
    public function payload(): array
    {
        $text = fn (string $value) => ['type' => 'text', 'text' => $value];

        return ['name' => $this->name, 'language' => ['code' => 'en'], 'components' => array_values(array_filter([
            $this->header === null ? null : ['type' => 'header', 'parameters' => [$text($this->header)]],
            ['type' => 'body', 'parameters' => array_map($text, $this->body)],
            $this->button === null ? null : ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [$text($this->button)]],
        ]))];
    }

    /** WhatsApp refuses new lines, tabs and long runs of spaces in a value. */
    private static function line(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
