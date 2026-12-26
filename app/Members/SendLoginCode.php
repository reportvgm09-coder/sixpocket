<?php

namespace App\Members;

use App\Models\Club;
use App\Models\Customer;
use App\Models\LoginCode;
use App\Models\Membership;
use App\WhatsApp\Outage;
use App\WhatsApp\SendFailed;
use App\WhatsApp\Template;
use App\WhatsApp\WhatsApp;
use Illuminate\Support\Facades\RateLimiter;

use function Illuminate\Support\defer;

/**
 * Sends a sign-in code to a member's WhatsApp. Whether the number is a
 * member's is only looked up after the page has been answered, so neither
 * the answer nor its speed gives it away.
 */
final class SendLoginCode
{
    public const DOWN = 'We can’t send codes right now. You can still book with your number.';

    public const TOO_MANY = 'Too many tries. Please wait a while, or book with your number.';

    public const TOO_SOON = 'Please wait 30 seconds before asking for another code.';

    private const HOUR = 3600;

    private const DAY = 86400;

    public function __construct(private readonly WhatsApp $whatsapp) {}

    public function available(): bool
    {
        return $this->whatsapp->ready() && ! Outage::now();
    }

    /**
     * @param  string  $phone  as stored
     *
     * @throws LoginRefused
     */
    public function handle(Club $club, string $phone, string $ip): LoginCode
    {
        if (! $this->available()) {
            throw new LoginRefused(self::DOWN);
        }

        $limits = config('sixpocket.members');
        if (RateLimiter::attempts($this->today()) >= $limits['codes_per_day']) {
            throw new LoginRefused(self::TOO_MANY);
        }
        // Counting first and looking after keeps two requests at once honest.
        if (RateLimiter::hit('member-code-wait:'.$phone, $limits['resend_seconds']) > 1) {
            throw new LoginRefused(self::TOO_SOON);
        }
        if (RateLimiter::hit('member-code-ip:'.$ip, self::HOUR) > $limits['codes_per_connection']
            || RateLimiter::hit('member-code-phone:'.$phone, self::HOUR) > $limits['codes_per_number']) {
            throw new LoginRefused(self::TOO_MANY);
        }

        $login = LoginCode::create(['phone' => $phone, 'sent_at' => now()]);
        defer(fn () => $this->send($club, $login));

        return $login;
    }

    private function send(Club $club, LoginCode $login): void
    {
        $customer = Customer::where('phone', $login->phone)->first();
        if (! $customer || ! Membership::current($club, $customer)) {
            return;
        }
        if (RateLimiter::hit($this->today(), self::DAY) > config('sixpocket.members.codes_per_day')) {
            return;
        }

        $code = sprintf('%06d', random_int(0, 999999));
        $login->update(['code_hash' => $login->hashOf($code)]);

        try {
            $this->whatsapp->send($login->phone, Template::loginCode($code));
        } catch (SendFailed $e) {
            if ($e->everyone) {
                Outage::noticed();
            }
            report($e);
        }
    }

    private function today(): string
    {
        return 'member-codes:'.now()->toDateString();
    }
}
