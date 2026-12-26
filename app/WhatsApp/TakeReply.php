<?php

namespace App\WhatsApp;

use App\Models\Club;
use App\Models\Customer;
use App\Support\IndianMobile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

use function Illuminate\Support\defer;

/**
 * Someone wrote to the club's sending number. Nobody reads it: STOP and
 * START are followed, and anything else is pointed to the club.
 */
final class TakeReply
{
    /** Meta repeats what it couldn't deliver for up to 7 days. */
    private const REMEMBER_DAYS = 8;

    private const STOPPED = "You won't get booking messages any more. Reply START to get them again.";

    private const STARTED = "You'll get booking messages again.";

    public function __construct(private readonly WhatsApp $whatsapp) {}

    /**
     * @param  array<string, mixed>  $message  one of the webhook's "messages"
     */
    public function handle(array $message): void
    {
        $id = $message['id'] ?? null;
        $number = is_string($message['from'] ?? null) ? $message['from'] : null;
        $userId = is_string($message['from_user_id'] ?? null) ? $message['from_user_id'] : null;
        $sent = (int) (is_scalar($message['timestamp'] ?? null) ? $message['timestamp'] : 0);
        $who = $number ?: $userId;
        if (! is_string($id) || ! $who || $sent < now()->subDays(self::REMEMBER_DAYS)->getTimestamp()
            || ! Cache::add('whatsapp:seen:'.sha1($id), true, now()->addDays(self::REMEMBER_DAYS + 1))) {
            return;
        }

        $body = data_get($message, 'text.body') ?? data_get($message, 'button.text');
        $word = is_string($body) ? mb_strtoupper(trim($body)) : '';

        if ($word === 'STOP' || $word === 'START') {
            $at = CarbonImmutable::createFromTimestamp($sent, config('app.timezone'));
            self::people($number, $userId)->each(fn (Customer $customer) => $customer
                ->update(['messages_stopped_at' => $word === 'STOP' ? $at : null]));
            $this->answer($who, $word === 'STOP' ? self::STOPPED : self::STARTED);
        } elseif ($sent >= now()->subDay()->getTimestamp()
            && Cache::add('whatsapp:answered:'.sha1($who), true, now()->addDay())) {
            $this->answer($who, self::pointer());
        }
    }

    /** By number when WhatsApp gives it, else by the id it gave us before. */
    private static function people(?string $number, ?string $userId)
    {
        $phone = $number ? IndianMobile::normalize($number) : null;
        $found = $phone ? Customer::where('phone', $phone)->get() : collect();

        return $found->isEmpty() && $userId ? Customer::where('whatsapp_user_id', $userId)->get() : $found;
    }

    private function answer(string $who, string $text): void
    {
        defer(fn () => rescue(fn () => $this->whatsapp->reply($who, $text)));
    }

    private static function pointer(): string
    {
        $club = Club::current();
        $contact = $club->whatsapp ?: $club->phone;
        $phone = $contact ? IndianMobile::normalize($contact) : null;

        return 'This number only sends booking messages. '
            .($contact ? 'Please call or WhatsApp us on '.($phone ? IndianMobile::display($phone) : $contact).'.' : 'Please ask at the club.');
    }
}
