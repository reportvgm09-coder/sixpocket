<?php

namespace App\Filament\Resources\Customers;

use App\Credit\Balance;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\OwnerResource;
use App\Models\Bill;
use App\Models\Club;
use App\Models\Customer;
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
 * Customers and what they owe (customers design, 7). Opened here to set a
 * credit limit or change an account; never added or removed as rows.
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
            ->withCount(['bills as visits' => fn (Builder $q) => $q->where('club_id', $club->id)->where('status', Bill::PAID)])
            ->withMax(['bills as last_visit' => fn (Builder $q) => $q->where('club_id', $club->id)->where('status', Bill::PAID)], 'paid_at')
            ->withSum(['creditEntries as owed_paise' => fn (Builder $q) => $q->where('club_id', $club->id)], 'amount_paise')
            ->with(['memberships', 'creditAccounts' => fn ($q) => $q->where('club_id', $club->id)]);
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny('Customers are added at the counter and by booking.');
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
                    ->description(fn (Customer $record) => $record->phone ? IndianMobile::display($record->phone).($record->isMember(Club::current()->id) ? ' · Member' : '') : null),
                TextColumn::make('owed_paise')->label('Owes')->sortable()->placeholder('—')
                    ->formatStateUsing(fn (int|string $state) => self::owedText((int) $state)),
                TextColumn::make('visits')->sortable(),
                TextColumn::make('last_visit')->label('Last visit')->date('j M Y')->placeholder('—')->sortable(),
                TextColumn::make('limit')->label('Credit limit')->placeholder('—')
                    ->state(function (Customer $record) {
                        $account = $record->creditAccounts->first();

                        return $account?->active ? Money::format($account->limit_paise) : null;
                    }),
            ])
            ->filters([
                Filter::make('members')->label('Members')->toggle()
                    ->query(fn (Builder $query) => $query->whereNotNull('phone')->whereHas('memberships', fn (Builder $q) => $q->where('club_id', Club::current()->id)->whereNull('ended_at'))),
                Filter::make('owes')->label('Owes money')->toggle()
                    ->query(fn (Builder $query) => $query->whereIn('customers.id', Balance::owing(Club::current())->filter(fn (int $p) => $p > 0)->keys())),
                Filter::make('approved')->label('Approved for credit')->toggle()
                    ->query(fn (Builder $query) => $query->whereHas('creditAccounts', fn (Builder $q) => $q->where('club_id', Club::current()->id)->where('active', true))),
            ])
            ->recordActions([ViewAction::make()]);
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
