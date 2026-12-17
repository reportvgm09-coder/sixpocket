<?php

namespace App\Filament\Resources\Rates;

use App\Filament\Resources\OwnerResource;
use App\Filament\Resources\Rates\Pages\EditRate;
use App\Filament\Resources\Rates\Pages\ListRates;
use App\Models\Club;
use App\Models\Rate;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * One price per game and mode (admin design, 9.3). A change applies to
 * tables started after it; a running table keeps the price it started at.
 */
class RateResource extends OwnerResource
{
    protected static ?string $model = Rate::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Club';

    protected static ?string $navigationLabel = 'Prices';

    protected static ?string $modelLabel = 'price';

    protected static ?int $navigationSort = 2;

    public static function label(Rate $rate): string
    {
        return $rate->game->label().($rate->mode ? ' · '.$rate->mode->label() : '');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('rupees_per_hour')->label('Price per hour (₹, GST included)')
                ->integer()->required()->minValue(1)->maxValue(100000)
                ->helperText('Tables already playing keep the price they started at.'),
            Select::make('tax_category_id')->label('Tax category')->required()
                ->options(fn () => Club::current()->taxCategories()->pluck('name', 'id')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('game')->label('Game')->state(fn (Rate $r) => self::label($r)),
                TextColumn::make('paise_per_hour')->label('Per hour')->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('taxCategory.name')->label('Tax category'),
            ])
            ->defaultSort('id')
            ->paginated(false)
            ->recordActions([EditAction::make()]);
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny('Prices are set per game.');
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny('Every game needs its price.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRates::route('/'),
            'edit' => EditRate::route('/{record}/edit'),
        ];
    }
}
