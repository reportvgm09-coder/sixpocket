<?php

namespace App\Sms;

use App\Support\Mode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Fast2SMS on its registered (DLT) route: see docs/sms-setup.md.
 */
final class Fast2Sms implements Sms
{
    /** Errors about the one number, not the account. */
    private const THIS_NUMBER = [411, 427, 995];

    public function ready(): bool
    {
        return Mode::isCloud() && collect(['key', 'sender_id', 'message_id'])
            ->every(fn (string $key) => filled(config("services.sms.{$key}")));
    }

    public function sendCode(string $phone, string $code): void
    {
        $config = config('services.sms');

        try {
            $response = Http::withHeaders(['authorization' => $config['key']])->acceptJson()->withoutRedirecting()
                ->connectTimeout(3)->timeout(8)
                ->post("{$config['url']}/dev/bulkV2", [
                    'route' => 'dlt',
                    'sender_id' => $config['sender_id'],
                    'message' => $config['message_id'],
                    'variables_values' => $code,
                    'flash' => 0,
                    'numbers' => substr($phone, -10),
                ]);
        } catch (ConnectionException) {
            throw new SmsFailed('No answer from the SMS service.');
        }

        // Its own wording stays out: it can repeat what was sent.
        $error = (int) $response->json('status_code');
        if ($response->failed() || $response->json('return') === false || $error >= 400) {
            throw new SmsFailed(self::reason($error ?: $response->status()), ! in_array($error, self::THIS_NUMBER, true));
        }
        if ($response->json('return') !== true) {
            throw new SmsFailed("The SMS service's answer wasn't clear.");
        }
    }

    /** What an error code means, for whoever runs the site. */
    private static function reason(int $code): string
    {
        return match ($code) {
            411, 995 => "The SMS service won't send to this number.",
            427 => 'This number has opted out of SMS from Fast2SMS.',
            412, 413 => 'The SMS key is wrong or switched off.',
            414 => "The SMS service doesn't allow this server's address.",
            416 => 'The SMS account has no balance left.',
            406 => 'The SMS sender name is wrong or not approved.',
            424, 425 => 'The registered text is wrong or not approved.',
            996 => "The SMS account's papers aren't checked yet.",
            999 => 'The SMS account needs its first payment.',
            default => "The SMS service refused it (code {$code}).",
        };
    }
}
