<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Support\Mode;
use App\WhatsApp\DueMessage;
use App\WhatsApp\SendBookingMessage;
use App\WhatsApp\WhatsApp;
use Illuminate\Console\Command;

class SendMessagesCommand extends Command
{
    protected $signature = 'messages:send';

    protected $description = 'Send customers the WhatsApp messages their bookings are due';

    /** It runs every minute: what is left over goes in the next one. */
    private const SECONDS = 45;

    public function handle(WhatsApp $whatsapp, SendBookingMessage $send): int
    {
        if (! Mode::isCloud() || ! $whatsapp->ready()) {
            return self::SUCCESS;
        }

        $started = hrtime(true);
        SendBookingMessage::giveUp(now());

        $bookings = Booking::where('starts_at', '>', now())->where('whatsapp', true)
            ->where(fn ($q) => $q->where('status', Booking::BOOKED)
                ->orWhere(fn ($q) => $q->where('status', Booking::CANCELLED)->whereNotNull('cancelled_by')))
            ->with('messages', 'customer')->orderBy('starts_at')->get()
            ->filter(fn (Booking $booking) => DueMessage::for($booking, now()) !== null);

        foreach ($bookings as $booking) {
            if ((hrtime(true) - $started) / 1e9 > self::SECONDS) {
                break;
            }
            rescue(fn () => $send->handle($booking, now()));
        }

        return self::SUCCESS;
    }
}
