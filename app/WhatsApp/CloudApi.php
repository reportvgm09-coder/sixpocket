<?php

namespace App\WhatsApp;

use App\Support\Mode;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Meta's WhatsApp Cloud API. Its settings come from .env only.
 */
final class CloudApi implements WhatsApp
{
    /** Errors that pass by themselves: too many at once, or trouble at Meta. */
    private const PASSING = [1, 2, 4, 80007, 130429, 131000, 131016, 131056, 131057, 133004];

    /** Errors about the one number, not the account. */
    private const THIS_NUMBER = [131021, 131026, 131047, 131049, 131050, 131056];

    public function ready(): bool
    {
        return Mode::isCloud() && collect(['token', 'phone_id', 'app_secret', 'verify_token'])
            ->every(fn (string $key) => filled(config("services.whatsapp.{$key}")));
    }

    public function send(string $phone, Template $template, ?string $reference = null): string
    {
        return $this->post(array_filter([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => ltrim($phone, '+'),
            'type' => 'template',
            'template' => $template->payload(),
            'biz_opaque_callback_data' => $reference,
        ]));
    }

    public function reply(string $to, string $text): void
    {
        $this->post([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            // Someone whose number WhatsApp hides is known by a user id instead.
            ...(preg_match('/^\+?\d+$/', $to) ? ['to' => ltrim($to, '+')] : ['recipient' => $to]),
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $text],
        ]);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function post(array $message): string
    {
        $config = config('services.whatsapp');

        try {
            $response = Http::withToken($config['token'])->acceptJson()->withoutRedirecting()
                ->connectTimeout(3)->timeout(8)
                ->post("{$config['url']}/{$config['version']}/{$config['phone_id']}/messages", $message);
        } catch (ConnectionException $e) {
            throw $this->unanswered($e);
        }

        if ($response->failed()) {
            throw $this->refused($response);
        }

        $id = $response->json('messages.0.id');

        return is_string($id) && $id !== '' ? $id : throw new SendFailed(SendFailed::NO_ANSWER, SendFailed::UNKNOWN);
    }

    private function unanswered(ConnectionException $e): SendFailed
    {
        // Guzzle keeps these apart: ConnectException is from before anything was sent.
        return $e->getPrevious() instanceof ConnectException
            ? new SendFailed("Couldn't reach WhatsApp.", SendFailed::RETRY)
            : new SendFailed(SendFailed::NO_ANSWER, SendFailed::UNKNOWN);
    }

    /** Meta's own wording stays out: it can repeat what was sent. */
    private function refused(Response $response): SendFailed
    {
        $code = (int) $response->json('error.code');
        $everyone = ! in_array($code, self::THIS_NUMBER, true);

        if ($response->serverError() || $response->status() === 429 || in_array($code, self::PASSING, true)) {
            return new SendFailed('WhatsApp is having trouble.', SendFailed::RETRY, $everyone);
        }

        return new SendFailed(self::reason($code), SendFailed::NEVER, $everyone);
    }

    /** What an error code means, for the owner. */
    public static function reason(int $code): string
    {
        return match (true) {
            $code === 131026 => "This number can't get WhatsApp messages.",
            in_array($code, [131049, 131050], true) => 'WhatsApp held this message back for this person.',
            in_array($code, [0, 3, 10, 190], true) || ($code >= 200 && $code < 300) => "The website's access to WhatsApp has ended. Tell your developer.",
            $code === 131042 => 'WhatsApp needs a working payment method. Check the Meta account.',
            $code >= 132000 && $code < 133000 => 'Meta doesn’t have this message text, or has paused it. See the setup guide.',
            in_array($code, [131031, 131048, 368], true) => 'WhatsApp has limited the club’s number. Check the Meta account.',
            in_array($code, [131045, 133010], true) => 'The club’s number isn’t registered with WhatsApp. See the setup guide.',
            default => "WhatsApp refused it (code {$code}).",
        };
    }
}
