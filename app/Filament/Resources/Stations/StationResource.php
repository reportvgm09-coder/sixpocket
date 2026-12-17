<?php

namespace App\Filament\Resources\Stations;

use App\Enums\Game;
use App\Filament\Resources\OwnerResource;
use App\Filament\Resources\Stations\Pages\CreateStation;
use App\Filament\Resources\Stations\Pages\EditStation;
use App\Filament\Resources\Stations\Pages\ListStations;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Rate;
use App\Models\Station;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rules\Unique;

/**
 * Tables and consoles, with their place on the floor map (admin design,
 * 9.4). One that was ever played or booked is switched off, not deleted.
 */
class StationResource extends OwnerResource
{
    protected static ?string $model = Station::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Club';

    protected static ?string $navigationLabel = 'Tables';

    protected static ?string $modelLabel = 'table';

    protected static ?int $navigationSort = 1;

    public const LABEL_SIDES = ['top' => 'Above', 'left' => 'Left', 'bottom' => 'Below', 'side' => 'Beside (consoles)'];

    public static function form(Schema $schema): Schema
    {
        $map = fn (string $name, string $label) => TextInput::make($name)->label($label)->integer()
            ->required()->minValue(0)->maxValue(1000)->live(debounce: 400);

        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->required()->maxLength(40),
                Select::make('game')->required()->live()
                    ->options(collect(Game::cases())->mapWithKeys(fn (Game $g) => [$g->value => $g->label()]))
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                        if (! Rate::where('club_id', Club::current()->id)->where('game', $value)->exists()) {
                            $fail('Set a price for this game first, under Prices.');
                        }
                    }),
                TextInput::make('number')->integer()->required()->minValue(1)->maxValue(99)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                        ->where('club_id', Club::current()->id)->where('game', $get('game')))
                    ->validationMessages(['unique' => 'There’s already a table of this game with this number.']),
                Toggle::make('active')->label('In use (switch off to stop bookings and walk-ins)')->default(true)->live(),
                View::make('filament.station-bookings')
                    ->viewData(fn (?Station $record) => ['bookings' => $record ? self::upcoming($record) : collect()])
                    ->visible(fn (?Station $record) => $record !== null && self::upcoming($record)->isNotEmpty()),
            ])->columnSpan(1),
            Section::make('Place on the floor map')->schema([
                Grid::make(2)->schema([
                    $map('map_x', 'Left'), $map('map_y', 'Top'),
                    $map('map_w', 'Width'), $map('map_h', 'Height'),
                    Select::make('rotation')->options([0 => '0°', 90 => '90°', 180 => '180°', 270 => '270°'])->default(0)->required()->live(),
                    Select::make('label_side')->label('Name shown')->options(self::LABEL_SIDES)->default('top')->required()->live(),
                ]),
                View::make('filament.map-preview')->viewData(fn (Get $get, ?Station $record) => [
                    'stations' => self::preview($record, $get),
                ]),
            ])->columnSpan(1),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('game')->formatStateUsing(fn (Game $state) => $state->label()),
                IconColumn::make('active')->label('In use')->boolean(),
            ])
            ->defaultSort('sort')
            ->paginated(false)
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    /**
     * The table's bookings from today on that haven't happened yet.
     *
     * @return Collection<int, Booking>
     */
    public static function upcoming(Station $station): Collection
    {
        return Booking::where('station_id', $station->id)->where('status', Booking::BOOKED)
            ->where('ends_at', '>', now())->orderBy('starts_at')->with('customer')->get();
    }

    /**
     * Every table's box on the map, the one being edited from the form.
     *
     * @return list<array{name: string, x: int, y: int, w: int, h: int, rotation: int, label: string, current: bool, active: bool}>
     */
    private static function preview(?Station $record, Get $get): array
    {
        $others = Station::where('club_id', Club::current()->id)->when($record, fn ($q) => $q->whereKeyNot($record->id))->get();
        $box = fn (Station $s) => ['name' => $s->name, 'x' => (int) $s->map_x, 'y' => (int) $s->map_y, 'w' => (int) $s->map_w, 'h' => (int) $s->map_h, 'rotation' => (int) $s->rotation, 'label' => (string) $s->label_side, 'current' => false, 'active' => (bool) $s->active];

        return [
            ...$others->map($box)->all(),
            [
                'name' => (string) ($get('name') ?: 'New table'),
                'x' => (int) $get('map_x'), 'y' => (int) $get('map_y'), 'w' => max(10, (int) $get('map_w')), 'h' => max(10, (int) $get('map_h')),
                'rotation' => (int) $get('rotation'), 'label' => (string) $get('label_side'), 'current' => true, 'active' => (bool) $get('active'),
            ],
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStations::route('/'),
            'create' => CreateStation::route('/create'),
            'edit' => EditStation::route('/{record}/edit'),
        ];
    }
}
