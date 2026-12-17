<?php

namespace App\Filament\Resources\CashCounts;

use App\Filament\Resources\CashCounts\Pages\ListCashCounts;
use App\Filament\Resources\Concerns\BusinessDayFilter;
use App\Filament\Resources\ReadOnlyResource;
use App\Models\CashCount;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cash counts (admin design, 7.4): one row per count at the counter. They
 * belong to the PC, so the owner can't change them.
 */
class CashCountResource extends ReadOnlyResource
{
    protected static ?string $model = CashCount::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?int $navigationSort = 4;

    public static function difference(CashCount $count): string
    {
        $difference = $count->differencePaise();

        return match (true) {
            $difference < 0 => Money::format(-$difference).' short',
            $difference > 0 => Money::format($difference).' over',
            default => 'Matches',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('counted_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('counter'))
            ->columns([
                TextColumn::make('counted_at')->label('When')->dateTime('j M Y, g:i A')->sortable()
                    ->description(fn (CashCount $record) => $record->counter?->name),
                TextColumn::make('expected_paise')->label('Expected')->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('counted_paise')->label('Counted')->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('difference')->label('Difference')->badge()
                    ->state(fn (CashCount $record) => self::difference($record))
                    ->color(fn (CashCount $record) => match (true) {
                        $record->differencePaise() < 0 => 'danger',
                        $record->differencePaise() > 0 => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('left_paise')->label('Left in the drawer')->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('handed_over')->label('Handed over')->state(fn (CashCount $record) => Money::format($record->handedOverPaise())),
                TextColumn::make('note')->placeholder('—')->wrap(),
            ])
            ->filters([BusinessDayFilter::make('dates', 'counted_at')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCashCounts::route('/')];
    }
}
