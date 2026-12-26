<?php

namespace App\Filament\Pages;

use App\Models\Activity;
use App\Models\Club;
use App\Models\Message;
use App\Support\IndianMobile;
use App\WhatsApp\SendFailed;
use App\WhatsApp\Template;
use App\WhatsApp\WhatsApp;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Customers' WhatsApp messages (WhatsApp design, section 5): what is sent,
 * a test, this month's count and what failed.
 */
class Messages extends SettingsPage
{
    protected static ?string $title = 'Messages';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 6;

    public const KINDS = [
        Message::BOOKED => 'Booked',
        Message::REMINDER => 'Reminder',
        Message::CHANGED => 'Changed',
        Message::CANCELLED => 'Cancelled',
        Message::TEST => 'Test',
    ];

    public const STATUSES = [
        Message::SENDING => 'Sending',
        Message::RETRY => 'Trying again',
        Message::SENT => 'Sent',
        Message::DELIVERED => 'Delivered',
        Message::READ => 'Read',
        Message::FAILED => 'Failed',
    ];

    private const TESTS_PER_HOUR = 10;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')->label('Send a test message')->icon('heroicon-o-paper-airplane')
                ->disabled(fn () => ! self::ready())
                ->modalDescription('Sends a sample booking confirmation. Meta charges for it like any other message.')
                ->schema([
                    TextInput::make('phone')->label('Mobile number')->tel()->required()
                        ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                            if (IndianMobile::normalize((string) $value) === null) {
                                $fail('Enter a 10-digit mobile number.');
                            }
                        }),
                ])
                ->modalSubmitActionLabel('Send')
                ->action(fn (array $data) => $this->sendTest(IndianMobile::normalize($data['phone']))),
        ];
    }

    protected function above(): array
    {
        return self::ready() ? [] : [View::make('filament.messages.not-set-up')];
    }

    protected function fields(): array
    {
        $switch = fn (string $kind, string $label, string $help) => Toggle::make($kind)->label($label)->helperText($help)
            ->disabled(fn () => ! self::ready());

        return [
            Section::make('Send on WhatsApp')
                ->description('A message you switch on covers bookings made from then on.')
                ->schema([
                    $switch(Message::BOOKED, 'Booked', 'As soon as a booking is made, online or by phone.'),
                    $switch(Message::REMINDER, 'Reminder', '2 hours before the start, if booked at least 3 hours ahead.'),
                    $switch(Message::CHANGED, 'Changed', 'When staff move a booking to another table or time.'),
                    $switch(Message::CANCELLED, 'Cancelled', 'When staff or you cancel a booking.'),
                ]),
        ];
    }

    protected function below(): array
    {
        // Read by the view itself, so a test just sent shows at once.
        return [View::make('filament.messages.activity')];
    }

    /**
     * @return Collection<int, Message>
     */
    public function failures(): Collection
    {
        return Message::where('club_id', Club::current()->id)->where('status', Message::FAILED)
            ->with('booking')->orderByDesc('sent_at')->orderByDesc('id')->limit(20)->get();
    }

    protected function load(): array
    {
        $club = Club::current();

        return collect(Message::KINDS)->mapWithKeys(fn (string $kind) => [$kind => $club->{"wa_{$kind}_since"} !== null])->all();
    }

    public function save(): void
    {
        if (! self::ready()) {
            Notification::make()->warning()->title('WhatsApp isn’t set up yet, so nothing was changed.')->send();

            return;
        }

        parent::save();
    }

    protected function store(array $data): void
    {
        $club = Club::current();
        $changed = [];
        foreach (Message::KINDS as $kind) {
            $on = (bool) ($data[$kind] ?? false);
            if ($on !== ($club->{"wa_{$kind}_since"} !== null)) {
                $club->{"wa_{$kind}_since"} = $on ? now() : null;
                $changed[] = $kind.($on ? ' on' : ' off');
            }
        }
        if ($changed !== []) {
            $club->save();
            Activity::record('messages.changed', $club, auth()->user(), ['switched' => $changed]);
        }
    }

    /**
     * @return array<string, int> messages that went out this month, by kind
     */
    public function counts(): array
    {
        $found = Message::where('club_id', Club::current()->id)->where('created_at', '>=', now()->startOfMonth())
            ->whereIn('status', [Message::SENT, Message::DELIVERED, Message::READ])
            ->toBase()->selectRaw('kind, COUNT(*) as n')->groupBy('kind')->pluck('n', 'kind');

        return array_map(fn (string $kind) => (int) ($found[$kind] ?? 0), array_combine(array_keys(self::KINDS), array_keys(self::KINDS)));
    }

    private function sendTest(string $phone): void
    {
        $key = 'whatsapp-test:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::TESTS_PER_HOUR)) {
            Notification::make()->warning()->title('That’s enough tests for now. Try again in an hour.')->send();

            return;
        }
        RateLimiter::hit($key, 3600);

        $club = Club::current();
        $start = now()->addDay()->setTime(19, 0);
        $message = Message::create(['club_id' => $club->id, 'kind' => Message::TEST, 'status' => Message::SENDING, 'sent_at' => now()]);

        try {
            $id = app(WhatsApp::class)->send($phone, Template::confirmed(
                'there', 'SP-TEST', $club->stations()->orderBy('sort')->value('name') ?? 'Snooker 1',
                $start->format('D j M').', 7:00 to 8:00 PM', '₹360', (int) $club->grace_minutes, 'SP-TEST',
            ), $message->id);
        } catch (SendFailed $e) {
            $message->update(['status' => Message::FAILED, 'reason' => $e->reason]);
            Notification::make()->danger()->title($e->reason)->send();

            return;
        }

        $message->update(['wa_id' => $id]);
        Message::whereKey($message->id)->where('status', Message::SENDING)->update(['status' => Message::SENT]);
        Notification::make()->success()->title('Test message sent')->body('It should arrive in a few seconds. If it doesn’t, look under "Didn’t go" below.')->send();
    }

    private static function ready(): bool
    {
        return app(WhatsApp::class)->ready();
    }
}
