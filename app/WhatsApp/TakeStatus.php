<?php

namespace App\WhatsApp;

use App\Models\Customer;
use App\Models\Message;

/**
 * WhatsApp's report on a message we sent. Reports can come twice and out
 * of order, so a message only ever moves forward.
 */
final class TakeStatus
{
    /**
     * @param  array<string, mixed>  $report  one of the webhook's "statuses"
     */
    public function handle(array $report): void
    {
        $id = self::text($report, 'id');
        $reference = self::text($report, 'biz_opaque_callback_data');
        $message = ($reference ? Message::find($reference) : null)
            ?? ($id ? Message::where('wa_id', $id)->first() : null);
        if (! $message) {
            return; // a login code, or cleared since
        }

        if ($id) {
            Message::whereKey($message->id)->whereNull('wa_id')->update(['wa_id' => $id]);
        }
        $userId = self::text($report, 'recipient_user_id');
        if ($userId && $message->booking?->customer_id) {
            // Not a change of theirs, so it doesn't count as an update.
            Customer::whereKey($message->booking->customer_id)->toBase()->update(['whatsapp_user_id' => $userId]);
        }

        $open = [Message::SENDING, Message::RETRY];
        $move = Message::whereKey($message->id);
        match (self::text($report, 'status')) {
            'sent' => $move->where(fn ($q) => $q->whereIn('status', $open)
                ->orWhere(fn ($q) => $q->where('status', Message::FAILED)->where('reason', SendFailed::NO_ANSWER)))
                ->update(['status' => Message::SENT, 'reason' => null]),
            'delivered' => $move->whereIn('status', [...$open, Message::SENT, Message::FAILED])
                ->update(['status' => Message::DELIVERED, 'reason' => null]),
            'read' => $move->update(['status' => Message::READ, 'reason' => null]),
            'failed' => $move->whereIn('status', [...$open, Message::SENT])
                ->update(['status' => Message::FAILED, 'reason' => CloudApi::reason((int) data_get($report, 'errors.0.code'))]),
            default => null,
        };
    }

    private static function text(array $from, string $key): ?string
    {
        $value = $from[$key] ?? null;

        return is_string($value) && $value !== '' && strlen($value) <= 128 ? $value : null;
    }
}
