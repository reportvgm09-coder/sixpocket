<?php

namespace App\Filament\Resources\Activity;

use App\Filament\Resources\Activity\Pages\ListActivity;
use App\Filament\Resources\OwnerResource;
use App\Models\Activity;
use App\Models\Club;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Who did what, and when (admin design, 9.9): the counter's log as the PC
 * sends it, and the owner's own changes. Read only.
 */
class ActivityResource extends OwnerResource
{
    protected static ?string $model = Activity::class;

    protected static string|\UnitEnum|null $navigationGroup = 'People and devices';

    protected static ?string $navigationLabel = 'Activity log';

    protected static ?string $modelLabel = 'activity';

    protected static ?string $pluralModelLabel = 'activity log';

    protected static ?string $slug = 'activity';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'subject']))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M, g:i A')->sortable(),
                TextColumn::make('user.name')->label('Who')->placeholder('Website'),
                TextColumn::make('action')->label('What')
                    ->formatStateUsing(fn (string $state) => Activity::actionLabel($state))
                    ->description(fn (Activity $record) => $record->details())
                    ->wrap(),
                TextColumn::make('subject_id')->label('About')
                    ->formatStateUsing(fn (Activity $record) => $record->subjectLabel())
                    ->placeholder('—'),
            ])
            ->filters([
                Filter::make('on')
                    ->schema([DatePicker::make('on')->label('Day')->native(false)->maxDate(now())])
                    ->query(fn (Builder $query, array $data) => $query->when($data['on'] ?? null, fn (Builder $q, $day) => $q->whereDate('created_at', $day)))
                    ->indicateUsing(fn (array $data) => ($data['on'] ?? null) ? 'On '.Carbon::parse($data['on'])->format('j M Y') : null),
                SelectFilter::make('user_id')->label('Login')
                    ->options(fn () => User::whereHas('clubs', fn (Builder $club) => $club->whereKey(Club::current()->id))->orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('action')->label('What')
                    ->options(fn () => Activity::where('club_id', Club::current()->id)->distinct()->orderBy('action')->pluck('action')
                        ->mapWithKeys(fn (string $action) => [$action => Activity::actionLabel($action)])),
            ])
            ->recordActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivity::route('/'),
        ];
    }
}
