<?php

namespace App\Filament\Resources\SpecialDays;

use App\Filament\Pages\OpeningHours;
use App\Filament\Resources\OwnerResource;
use App\Filament\Resources\SpecialDays\Pages\CreateSpecialDay;
use App\Filament\Resources\SpecialDays\Pages\EditSpecialDay;
use App\Filament\Resources\SpecialDays\Pages\ListSpecialDays;
use App\Models\Club;
use App\Models\SpecialDay;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * A date that is closed or has its own hours, with a note shown on the
 * site ("Closed for Diwali") (admin design, 9.5).
 */
class SpecialDayResource extends OwnerResource
{
    protected static ?string $model = SpecialDay::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Club';

    protected static ?string $navigationLabel = 'Special days';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        $times = OpeningHours::halfHours();
        $open = fn (Get $get) => ! $get('closed');

        return $schema->components([
            DatePicker::make('date')->required()->native(false)->displayFormat('D j M Y')
                ->minDate(fn () => today())
                ->rule(fn () => 'after_or_equal:'.today()->toDateString())
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('club_id', Club::current()->id))
                ->validationMessages(['after_or_equal' => 'Pick today or a later date.', 'unique' => 'This date already has its own hours.']),
            Toggle::make('closed')->label('Closed all day')->default(true)->live(),
            Select::make('opens_at')->label('Opens')->options($times)->visible($open)->required($open),
            Select::make('closes_at')->label('Closes')->options($times)->visible($open)->required($open)
                ->helperText('Before opening time means after midnight.')
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                    if ($value !== null && $value === $get('opens_at')) {
                        $fail('Closing can’t be the same as opening.');
                    }
                }),
            TextInput::make('note')->label('Note shown on the site')->maxLength(80)->placeholder('Closed for Diwali'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')->date('D j M Y')->sortable(),
                TextColumn::make('hours')->state(fn (SpecialDay $day) => $day->closed ? 'Closed'
                    : date('g:i A', strtotime('2000-01-01 '.$day->opens_at)).' – '.date('g:i A', strtotime('2000-01-01 '.$day->closes_at))),
                TextColumn::make('note')->placeholder('—'),
            ])
            ->defaultSort('date', 'desc')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    /**
     * Past days stay as they were: they decide which night old bills belong to.
     */
    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return $record->date->lessThan(today()) ? Response::deny('This day has passed.') : parent::getEditAuthorizationResponse($record);
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return $record->date->lessThan(today()) ? Response::deny('This day has passed.') : parent::getDeleteAuthorizationResponse($record);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toStored(array $data): array
    {
        if ($data['closed'] ?? false) {
            $data['opens_at'] = null;
            $data['closes_at'] = null;
        }
        $data['note'] = filled($data['note'] ?? null) ? trim($data['note']) : null;

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSpecialDays::route('/'),
            'create' => CreateSpecialDay::route('/create'),
            'edit' => EditSpecialDay::route('/{record}/edit'),
        ];
    }
}
