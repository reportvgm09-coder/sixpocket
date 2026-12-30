<?php

namespace App\Filament\Resources\Bills;

use App\Counter\CounterBoard;
use App\Filament\Resources\Bills\Pages\ListBills;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Concerns\BusinessDayFilter;
use App\Filament\Resources\ReadOnlyResource;
use App\Models\Bill;
use App\Models\Payment;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Bills (admin design, 7.5): searched and opened, never changed here.
 */
class BillResource extends ReadOnlyResource
{
    protected static ?string $model = Bill::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?int $navigationSort = 5;

    public const STATUSES = [Bill::OPEN => 'Open', Bill::PAID => 'Paid', Bill::CANCELLED => 'Cancelled'];

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', Bill::SPLIT)->with(['payments', 'sessions.station', 'splitFrom.sessions.station']))
            ->searchPlaceholder('Invoice number or customer')
            ->columns([
                TextColumn::make('invoice_number')->label('Bill')->placeholder('Open bill')
                    ->description(fn (Bill $record) => self::what($record))
                    ->searchable(query: fn (Builder $query, string $search) => $query
                        ->where('invoice_number', 'like', '%'.trim($search).'%')
                        ->orWhereHas('sessions', fn (Builder $q) => $q->where('customer_name', 'like', '%'.trim($search).'%'))),
                TextColumn::make('created_at')->label('Opened')->dateTime('j M, g:i A')->sortable(),
                TextColumn::make('paid_at')->label('Paid')->dateTime('j M, g:i A')->placeholder('—')->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        Bill::PAID => 'success',
                        Bill::CANCELLED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('total_paise')->label('Total')->formatStateUsing(fn (int $state) => Money::format($state))->sortable(),
                TextColumn::make('paid_by')->label('Paid by')->placeholder('—')
                    ->state(fn (Bill $record) => $record->payments->map(fn (Payment $p) => Payment::METHODS[$p->method] ?? $p->method)->unique()->join(' + ')),
            ])
            ->filters([
                BusinessDayFilter::make('dates', 'created_at'),
                SelectFilter::make('status')->options(self::STATUSES),
                SelectFilter::make('method')->label('Paid by')->options(Payment::METHODS)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, string $method) => $q->whereHas('payments', fn (Builder $p) => $p->where('method', $method)))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    /** Where the bill came from: its tables and customer, or the café. */
    public static function what(Bill $bill): string
    {
        if ($bill->split_from_id !== null) {
            return CounterBoard::label($bill).' (share)';
        }
        $tables = $bill->sessions->map(fn ($s) => $s->station?->name)->filter()->unique()->join(', ');
        $customer = $bill->sessions->pluck('customer_name')->filter()->first();

        return trim(($tables !== '' ? $tables : 'Café').($customer ? ' · '.$customer : ''));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBills::route('/'),
            'view' => ViewBill::route('/{record}'),
        ];
    }
}
