<?php

namespace App\Filament\Resources\ExpenseCategories;

use App\Filament\Resources\ExpenseCategories\Pages\CreateExpenseCategory;
use App\Filament\Resources\ExpenseCategories\Pages\EditExpenseCategory;
use App\Filament\Resources\ExpenseCategories\Pages\ListExpenseCategories;
use App\Filament\Resources\OwnerResource;
use App\Models\Activity;
use App\Models\Club;
use App\Models\ExpenseCategory;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/**
 * The short list of what expenses are for (admin design, 7.3). A category in
 * use is hidden, never deleted.
 */
class ExpenseCategoryResource extends OwnerResource
{
    protected static ?string $model = ExpenseCategory::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Money';

    protected static ?string $modelLabel = 'expense category';

    protected static bool $shouldRegisterNavigation = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(40)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('club_id', Club::current()->id)),
            TextInput::make('sort')->label('Order')->integer()->minValue(0)->maxValue(999)->default(0)
                ->helperText('Lower numbers come first.'),
            Toggle::make('hidden')->label('Hidden')->helperText('Hidden categories can’t be picked for new expenses.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('expenses_count')->counts('expenses')->label('Expenses'),
                ToggleColumn::make('hidden')->label('Hidden')
                    ->afterStateUpdated(fn (ExpenseCategory $record) => Activity::record('expense_category.changed', $record, auth()->user(), ['fields' => ['hidden']])),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->after(fn (ExpenseCategory $record) => Activity::record('expense_category.deleted', $record, auth()->user())),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExpenseCategories::route('/'),
            'create' => CreateExpenseCategory::route('/create'),
            'edit' => EditExpenseCategory::route('/{record}/edit'),
        ];
    }
}
