<?php

namespace App\Filament\Resources\Bookings;

use App\Booking\BookingException;
use App\Booking\CancelBooking;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Resources\Concerns\BusinessDayFilter;
use App\Filament\Resources\ReadOnlyResource;
use App\Models\Booking;
use App\Models\Message;
use App\Support\Money;
use App\WhatsApp\WhatsApp;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Bookings (admin design, 7.6): searched and opened; the owner can cancel a
 * booked one with a reason, even while the club PC is offline.
 */
class BookingResource extends ReadOnlyResource
{
    protected static ?string $model = Booking::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?int $navigationSort = 6;

    public const STATUSES = [
        Booking::BOOKED => 'Booked', Booking::CHECKED_IN => 'Checked in', Booking::COMPLETED => 'Completed',
        Booking::CANCELLED => 'Cancelled', Booking::NO_SHOW => 'No-show',
    ];

    public const SOURCES = [Booking::ONLINE => 'Online', Booking::PHONE => 'Phone'];

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'station']))
            ->searchPlaceholder('Code or phone')
            ->columns([
                TextColumn::make('code')->label('Booking')->weight('bold')
                    ->description(fn (Booking $record) => $record->customerName())
                    ->searchable(query: fn (Builder $query, string $search) => self::search($query, $search)),
                TextColumn::make('starts_at')->label('When')->sortable()
                    ->formatStateUsing(fn (Booking $record) => $record->starts_at->format('D j M, g:i A').' – '.$record->ends_at->format('g:i A')),
                TextColumn::make('station.name')->label('Table'),
                TextColumn::make('customer.phone')->label('Phone'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        Booking::BOOKED => 'warning',
                        Booking::CHECKED_IN, Booking::COMPLETED => 'success',
                        Booking::NO_SHOW => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('source')->label('Made')->formatStateUsing(fn (string $state) => self::SOURCES[$state] ?? $state),
                TextColumn::make('quoted_paise')->label('Quoted')->formatStateUsing(fn (int $state) => Money::format($state)),
            ])
            ->filters([
                BusinessDayFilter::make('dates', 'starts_at'),
                SelectFilter::make('status')->options(self::STATUSES),
                SelectFilter::make('source')->label('Made')->options(self::SOURCES),
            ])
            ->recordActions([ViewAction::make(), self::cancelAction()]);
    }

    /**
     * Cancel a booked booking with a reason. On a club with a PC it goes
     * down like a customer's cancel; a check-in made on the PC first wins.
     */
    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Cancel')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Booking $record) => $record->status === Booking::BOOKED)
            ->modalHeading(fn (Booking $record) => "Cancel booking {$record->code}?")
            ->modalDescription(fn (Booking $record) => self::cancelNote($record).' If the club PC is offline and checks them in before it hears about this, the check-in stands.')
            ->schema([
                TextInput::make('reason')->label('Why')->required()->minLength(3)->maxLength(120)
                    ->validationMessages(['required' => 'Say why the booking is cancelled.', 'min' => 'Say why the booking is cancelled.']),
            ])
            ->modalSubmitActionLabel('Cancel booking')
            ->action(function (Booking $record, array $data) {
                try {
                    app(CancelBooking::class)->handle($record, now(), auth()->user(), $data['reason']);
                } catch (BookingException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    return;
                }
                Notification::make()->success()->title("Booking {$record->code} cancelled.")->send();
            });
    }

    /** Whether the customer will hear of a cancel without being called. */
    public static function cancelNote(Booking $booking): string
    {
        return app(WhatsApp::class)->ready() && $booking->willHear(Message::CANCELLED) && $booking->messages()->exists()
            ? 'The customer will get a WhatsApp message within a minute or two.'
            : 'The customer isn’t told automatically: call or WhatsApp them.';
    }

    /**
     * By booking code, or by phone however it's typed (98111 12222,
     * +91 98111-12222).
     */
    private static function search(Builder $query, string $search): Builder
    {
        $search = trim($search);
        $digits = preg_replace('/\D/', '', $search);
        if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        return $query->where(fn (Builder $q) => $q
            ->where('code', 'like', '%'.strtoupper($search).'%')
            ->when(strlen($digits) >= 4, fn (Builder $q) => $q->orWhereHas('customer', fn (Builder $c) => $c->where('phone', 'like', '%'.$digits.'%'))));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookings::route('/'),
            'view' => ViewBooking::route('/{record}'),
        ];
    }
}
