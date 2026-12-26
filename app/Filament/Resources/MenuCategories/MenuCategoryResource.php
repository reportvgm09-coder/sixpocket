<?php

namespace App\Filament\Resources\MenuCategories;

use App\Filament\Resources\MenuCategories\Pages\CreateMenuCategory;
use App\Filament\Resources\MenuCategories\Pages\EditMenuCategory;
use App\Filament\Resources\MenuCategories\Pages\ListMenuCategories;
use App\Filament\Resources\OwnerResource;
use App\Models\Activity;
use App\Models\Club;
use App\Models\MenuCategory;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/**
 * Café menu categories (admin design, 9.7): name, order and the tax category
 * their items use unless an item sets its own.
 */
class MenuCategoryResource extends OwnerResource
{
    protected static ?string $model = MenuCategory::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Club';

    protected static ?string $modelLabel = 'menu category';

    protected static bool $shouldRegisterNavigation = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(40)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('club_id', Club::current()->id)),
            Select::make('tax_category_id')->label('Tax category')->required()
                ->options(fn () => Club::current()->taxCategories()->pluck('name', 'id')),
            TextInput::make('sort')->label('Order')->integer()->minValue(0)->maxValue(9999)->default(0)
                ->helperText('Lower numbers come first.'),
            Toggle::make('kitchen')->label('Sent to the kitchen')->default(true)
                ->helperText('Turn off for things handed over at the counter, like bottled water.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('taxCategory.name')->label('Tax category'),
                TextColumn::make('items_count')->counts('items')->label('Items'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->after(fn (MenuCategory $record) => Activity::record('menu_category.deleted', $record, auth()->user())),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenuCategories::route('/'),
            'create' => CreateMenuCategory::route('/create'),
            'edit' => EditMenuCategory::route('/{record}/edit'),
        ];
    }
}
