<?php

namespace App\Filament\Resources\Staff;

use App\Auth\SignOutEverywhere;
use App\Enums\Role;
use App\Filament\Resources\OwnerResource;
use App\Filament\Resources\Staff\Pages\CreateStaff;
use App\Filament\Resources\Staff\Pages\EditStaff;
use App\Filament\Resources\Staff\Pages\ListStaff;
use App\Models\Activity;
use App\Models\Club;
use App\Models\User;
use App\Support\IndianMobile;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The club's logins (admin design, 9.8): add one with a password the owner
 * sets, switch it off, reset its password, sign it out everywhere.
 */
class StaffResource extends OwnerResource
{
    protected static ?string $model = User::class;

    protected static string|\UnitEnum|null $navigationGroup = 'People and devices';

    protected static ?string $navigationLabel = 'Staff';

    protected static ?string $modelLabel = 'staff login';

    protected static ?string $slug = 'staff';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        $isMe = fn (?Model $record) => $record !== null && $record->is(auth()->user());

        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(60),
                Select::make('role')->required()->default(Role::Staff->value)
                    ->options([Role::Staff->value => 'Staff: the counter only', Role::Owner->value => 'Owner: the counter and these pages'])
                    ->rule(fn (?Model $record) => function (string $attribute, mixed $value, Closure $fail) use ($record, $isMe) {
                        if ($isMe($record) && $value !== Role::Owner->value) {
                            $fail('You can’t change your own role. Another owner can.');
                        }
                    }),
                TextInput::make('phone')->label('Mobile number')->tel()->maxLength(20)
                    ->requiredWithout('email')
                    ->validationMessages(['required_without' => 'Enter a mobile number or an email.'])
                    ->rule(fn (?Model $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                        if (blank($value)) {
                            return;
                        }
                        $phone = IndianMobile::normalize((string) $value);
                        if ($phone === null) {
                            $fail('Enter a 10-digit mobile number.');
                        } elseif (User::where('phone', $phone)->whereKeyNot($record?->getKey())->exists()) {
                            $fail('Another login already uses this number.');
                        }
                    }),
                TextInput::make('email')->email()->maxLength(255)
                    ->rule(fn (?Model $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                        if (filled($value) && User::where('email', mb_strtolower(trim($value)))->whereKeyNot($record?->getKey())->exists()) {
                            $fail('Another login already uses this email.');
                        }
                    }),
                TextInput::make('password')->password()->revealable()->required()
                    ->minLength(8)->maxLength(255)
                    ->helperText('Tell them this password. It can’t be shown again; you can set a new one later.')
                    ->visibleOn('create'),
                Toggle::make('active')->label('Can sign in')->default(true)->visibleOn('edit')
                    ->helperText('Off: signed out on the next page, here and on the club PC.')
                    ->rule(fn (?Model $record) => function (string $attribute, mixed $value, Closure $fail) use ($record, $isMe) {
                        if ($isMe($record) && ! $value) {
                            $fail('You can’t switch off your own login.');
                        }
                    }),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->description(fn (User $record) => $record->email),
                TextColumn::make('phone')->label('Mobile')->formatStateUsing(fn (?string $state) => $state ? IndianMobile::display($state) : null)->placeholder('—'),
                TextColumn::make('club_role')->label('Role')->badge()
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => $state === Role::Owner->value ? 'primary' : 'gray'),
                IconColumn::make('active')->label('Can sign in')->boolean(),
                TextColumn::make('last_active_at')->label('Last active')->dateTime('j M, g:i A')->placeholder('—')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('resetPassword')->label('Reset password')->icon('heroicon-o-key')->color('gray')
                    ->modalHeading(fn (User $record) => 'New password for '.$record->name)
                    ->modalDescription('If someone else may know the old one, sign the login out everywhere too.')
                    ->schema([
                        TextInput::make('password')->label('New password')->password()->revealable()->required()->minLength(8)->maxLength(255),
                    ])
                    ->action(function (User $record, array $data) {
                        $record->update(['password' => $data['password']]);
                        Activity::record('user.password_reset', $record, auth()->user());
                        Notification::make()->success()->title('Password changed')->send();
                    }),
                Action::make('signOutEverywhere')->label('Sign out everywhere')->icon('heroicon-o-arrow-right-start-on-rectangle')->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record) => 'Sign '.$record->name.' out everywhere?')
                    ->modalDescription(fn (User $record) => $record->is(auth()->user())
                        ? 'Every phone and computer signed in as you is signed out, this one and the club PC included.'
                        : 'Every phone and computer signed in as them is signed out, the club PC included, even ones set to keep them signed in.')
                    ->action(function (User $record) {
                        app(SignOutEverywhere::class)->handle($record, auth()->user());
                        Notification::make()->success()->title('Signed out everywhere')->send();
                    }),
                DeleteAction::make()
                    ->hidden(fn (User $record) => $record->is(auth()->user()))
                    ->after(fn (User $record) => Activity::record('user.deleted', $record, auth()->user())),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $clubId = Club::current()->id;

        return User::query()
            ->whereHas('clubs', fn (Builder $club) => $club->whereKey($clubId))
            ->addSelect([
                'club_role' => DB::table('club_user')->select('role')
                    ->whereColumn('club_user.user_id', 'users.id')->where('club_user.club_id', $clubId)->limit(1),
                'last_active_at' => DB::table('activity_log')->selectRaw('max(created_at)')
                    ->whereColumn('activity_log.user_id', 'users.id')->where('activity_log.club_id', $clubId),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaff::route('/'),
            'create' => CreateStaff::route('/create'),
            'edit' => EditStaff::route('/{record}/edit'),
        ];
    }

    /**
     * The login's own columns as stored: +91 and 10 digits, a lower-case email.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toStored(array $data): array
    {
        $data['phone'] = filled($data['phone'] ?? null) ? IndianMobile::normalize((string) $data['phone']) : null;
        $data['email'] = filled($data['email'] ?? null) ? mb_strtolower(trim((string) $data['email'])) : null;
        $data['name'] = trim((string) $data['name']);
        unset($data['role']);

        return $data;
    }
}
