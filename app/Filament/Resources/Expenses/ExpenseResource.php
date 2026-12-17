<?php

namespace App\Filament\Resources\Expenses;

use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\OwnerResource;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Support\Money;
use App\Support\Photos;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Expenses (admin design, 7.3): the owner's, recorded here, and the
 * paid-outs from the counter's cash drawer, read only (they belong to the PC).
 */
class ExpenseResource extends OwnerResource
{
    protected static ?string $model = Expense::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?int $navigationSort = 3;

    private const FROM_COUNTER = 'Paid-outs recorded at the counter can only be undone there.';

    /**
     * Paid-outs from the counter belong to the PC: the website never edits them.
     */
    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return $record->fromCounter() ? Response::deny(self::FROM_COUNTER) : parent::getEditAuthorizationResponse($record);
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return $record->fromCounter() ? Response::deny(self::FROM_COUNTER) : parent::getDeleteAuthorizationResponse($record);
    }

    public static function form(Schema $schema): Schema
    {
        $categories = fn (?Model $record) => ExpenseCategory::where('club_id', Club::current()->id)
            ->where(fn (Builder $q) => $q->where('hidden', false)->when($record, fn (Builder $q) => $q->orWhere('id', $record->expense_category_id)));

        return $schema->components([
            Section::make()->columns(2)->schema([
                DatePicker::make('spent_on')->label('Date')->required()->default(fn () => now()->toDateString())
                    ->maxDate(fn () => now()->toDateString())
                    ->validationMessages(['before_or_equal' => 'The date can’t be in the future.']),
                Select::make('expense_category_id')->label('Category')->required()
                    ->options(fn (?Model $record) => $categories($record)->orderBy('sort')->orderBy('name')->pluck('name', 'id'))
                    ->rule(fn (?Model $record) => Rule::in($categories($record)->pluck('id')->all())),
                TextInput::make('rupees')->label('Amount (₹)')->required()->integer()->minValue(1)->maxValue(10000000)
                    ->validationMessages(['min' => 'Enter an amount above zero.']),
                Select::make('method')->label('Paid by')->required()->options(Expense::METHODS)->default('bank'),
                Textarea::make('note')->maxLength(200)->rows(2)->columnSpanFull(),
                FileUpload::make('photo_path')->label('Photo of the bill or receipt')->image()->disk('public')
                    ->maxSize(10240)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => Photos::store($file, 'receipts'))
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('spent_on', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'recorder']))
            ->columns([
                TextColumn::make('spent_on')->label('Date')->date('j M Y')->sortable(),
                TextColumn::make('category.name')->label('Category')->description(fn (Expense $record) => $record->note),
                TextColumn::make('amount_paise')->label('Amount')->formatStateUsing(fn (int $state) => Money::format($state))->sortable(),
                TextColumn::make('method')->label('Paid by')->formatStateUsing(fn (string $state) => Expense::METHODS[$state] ?? $state),
                TextColumn::make('recorder.name')->label('By'),
                TextColumn::make('source')->label('Where')->badge()
                    ->formatStateUsing(fn (string $state) => $state === Expense::COUNTER ? 'Counter' : 'Owner pages')
                    ->color(fn (string $state) => $state === Expense::COUNTER ? 'warning' : 'gray'),
            ])
            ->filters([
                Filter::make('dates')
                    ->schema([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('until')->label('Until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $from) => $q->whereDate('spent_on', '>=', $from))
                        ->when($data['until'] ?? null, fn (Builder $q, $until) => $q->whereDate('spent_on', '<=', $until)))
                    ->indicateUsing(function (array $data): ?string {
                        $from = ($data['from'] ?? null) ? Carbon::parse($data['from'])->format('j M') : null;
                        $until = ($data['until'] ?? null) ? Carbon::parse($data['until'])->format('j M') : null;

                        return match (true) {
                            $from && $until => "{$from} to {$until}",
                            (bool) $from => "From {$from}",
                            (bool) $until => "Until {$until}",
                            default => null,
                        };
                    }),
                SelectFilter::make('expense_category_id')->label('Category')
                    ->options(fn () => ExpenseCategory::where('club_id', Club::current()->id)->orderBy('sort')->pluck('name', 'id')),
                SelectFilter::make('source')->label('Where')
                    ->options([Expense::PANEL => 'Owner pages', Expense::COUNTER => 'Counter']),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->after(fn (Expense $record) => Activity::record('expense.deleted', $record, auth()->user(), ['amount_paise' => $record->amount_paise])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExpenses::route('/'),
            'create' => CreateExpense::route('/create'),
            'edit' => EditExpense::route('/{record}/edit'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toStored(array $data): array
    {
        $data['amount_paise'] = (int) $data['rupees'] * 100;
        $data['note'] = filled($data['note'] ?? null) ? trim((string) $data['note']) : null;
        unset($data['rupees']);

        return $data;
    }
}
