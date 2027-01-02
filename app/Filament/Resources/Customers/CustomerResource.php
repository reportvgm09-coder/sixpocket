<?php

namespace App\Filament\Resources\Customers;

use App\Credit\Balance;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\OwnerResource;
use App\Models\Bill;
use App\Models\Club;
use App\Models\Customer;
use App\Models\Membership;
use App\Support\IndianMobile;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Customers and what they owe (customers design, 7). Opened here to change a
 * membership or an account. Add customer on the list checks the number first.
 */
class CustomerResource extends OwnerResource
{
    protected static ?string $model = Customer::class;

    protected static ?string $slug = 'customers';

    protected static string|\UnitEnum|null $navigationGroup = 'People and devices';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 2;

    /**
     * Customers are shared between clubs: this lists everyone with a number,
     * with this club's figures.
     */
    public static function getEloquentQuery(): Builder
    {
        $club = Club::current();

        return Customer::query()
            ->where(fn (Builder $q) => $q->whereNotNull('phone')
                ->orWhereHas('creditEntries', fn (Builder $q) => $q->where('club_id', $club->id)))
            ->withCount([
                'bills as other_visits' => fn (Builder $q) => $q->where('club_id', $club->id)->where('status', Bill::PAID)->notForOwnGame(),
                'games as games_played' => fn (Builder $q) => $q->where('play_sessions.club_id', $club->id)->whereNotNull('ended_at'),
            ])
            ->withMax(['games as last_game' => fn (Builder $q) => $q->where('play_sessions.club_id', $club->id)], 'ended_at')
            ->withMax(['bills as last_bill' => fn (Builder $q) => $q->where('club_id', $club->id)->where('status', Bill::PAID)], 'paid_at')
            ->withSum(['creditEntries as owed_paise' => fn (Builder $q) => $q->where('club_id', $club->id)], 'amount_paise')
            ->with('memberships');
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny('Use Add customer, which checks the number first.');
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny('Use Delete details, which keeps the account.');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->searchPlaceholder('Name or mobile number')
            ->columns([
                TextColumn::make('name')->searchable(['name', 'phone'])->sortable()
                    ->formatStateUsing(fn (Customer $record) => $record->displayName())
                    ->description(fn (Customer $record) => $record->phone ? IndianMobile::display($record->phone).(($label = $record->memberLabel(Club::current()->id)) ? ' · '.$label : '') : null),
                TextColumn::make('owed_paise')->label('Owes')->sortable()->placeholder('—')
                    ->formatStateUsing(fn (int|string $state) => self::owedText((int) $state)),
                TextColumn::make('visits')->state(fn (Customer $record) => $record->other_visits + $record->games_played)
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw('other_visits + games_played '.($direction === 'desc' ? 'desc' : 'asc'))),
                TextColumn::make('last_visit')->label('Last visit')->date('j M Y')->placeholder('—')
                    ->state(fn (Customer $record) => max($record->last_game, $record->last_bill))
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw("CASE WHEN COALESCE(last_game, '') > COALESCE(last_bill, '') THEN last_game ELSE last_bill END ".($direction === 'desc' ? 'desc' : 'asc'))),
            ])
            ->filters([
                Filter::make('members')->label('Members')->toggle()
                    ->query(fn (Builder $query) => self::members($query)),
                Filter::make('exclusive')->label('Exclusive members')->toggle()
                    ->query(fn (Builder $query) => self::members($query, ['type' => Membership::EXCLUSIVE])),
                Filter::make('owes')->label('Owes money')->toggle()
                    ->query(fn (Builder $query) => $query->whereIn('customers.id', Balance::owing(Club::current())->filter(fn (int $p) => $p > 0)->keys())),
            ])
            ->recordActions([ViewAction::make()]);
    }

    /** Members of this club now, with these values on their membership. */
    private static function members(Builder $query, array $having = []): Builder
    {
        return $query->whereNotNull('phone')->whereHas('memberships', fn (Builder $q) => $q
            ->where('club_id', Club::current()->id)->whereNull('ended_at')->where($having));
    }

    public static function owedText(int $paise): string
    {
        return match (true) {
            $paise > 0 => Money::format($paise),
            $paise < 0 => 'Club owes '.Money::format(-$paise),
            default => '—',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'view' => ViewCustomer::route('/{record}'),
        ];
    }
}
