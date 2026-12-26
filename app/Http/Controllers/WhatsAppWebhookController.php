<?php

namespace App\Http\Controllers;

use App\WhatsApp\TakeReply;
use App\WhatsApp\TakeStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where Meta reports deliveries and passes on replies.
 */
final class WhatsAppWebhookController extends Controller
{
    /** Meta checks once that this address is ours. */
    public function verify(Request $request): Response
    {
        $token = (string) config('services.whatsapp.verify_token');
        $given = $request->query('hub_verify_token');
        abort_unless($token !== '' && is_string($given) && hash_equals($token, $given), 403);

        $challenge = $request->query('hub_challenge');

        return response(is_string($challenge) ? $challenge : '', 200, ['Content-Type' => 'text/plain']);
    }

    public function store(Request $request, TakeStatus $status, TakeReply $reply): Response
    {
        $secret = (string) config('services.whatsapp.app_secret');
        $signature = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        abort_unless($secret !== '' && hash_equals($signature, (string) $request->header('X-Hub-Signature-256')), 403);

        $report = json_decode($request->getContent(), true);
        foreach (self::rows($report, 'entry') as $entry) {
            foreach (self::rows($entry, 'changes') as $change) {
                $value = $change['value'] ?? null;
                if (($change['field'] ?? null) !== 'messages'
                    || (string) data_get($value, 'metadata.phone_number_id') !== (string) config('services.whatsapp.phone_id')) {
                    continue;
                }
                // Always 200 from here, or Meta sends the whole report again.
                foreach (self::rows($value, 'statuses') as $row) {
                    rescue(fn () => $status->handle($row));
                }
                foreach (self::rows($value, 'messages') as $row) {
                    rescue(fn () => $reply->handle($row));
                }
            }
        }

        return response('', 200);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function rows(mixed $from, string $key): array
    {
        $rows = is_array($from) ? ($from[$key] ?? null) : null;

        return is_array($rows) ? array_values(array_filter($rows, is_array(...))) : [];
    }
}
