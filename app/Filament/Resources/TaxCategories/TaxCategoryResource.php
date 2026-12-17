<?php

namespace App\Filament\Resources\TaxCategories;

use App\Filament\Resources\OwnerResource;
use App\Filament\Resources\TaxCategories\Pages\CreateTaxCategory;
use App\Filament\Resources\TaxCategories\Pages\EditTaxCategory;
use App\Filament\Resources\TaxCategories\Pages\ListTaxCategories;
use App\Models\Club;
use App\Models\TaxCategory;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/**
 * GST rates and SAC/HSN codes (admin design, 9.2). Paid bills keep the
 * figures stored when they were paid.
 */
class TaxCategoryResource extends OwnerResource
{
    protected static ?string $model = TaxCategory::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Club';

    protected static ?string $navigationLabel = 'Tax categories';

    protected static ?int $navigationSort = 7;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(60)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('club_id', Club::current()->id)),
            TextInput::make('rate_percent')->label('GST rate (%)')->numeric()->required()
                ->minValue(0)->maxValue(28)->step(0.25)
                ->helperText('Changes apply to bills paid after the change.'),
            TextInput::make('hsn_sac')->label('SAC or HSN code')->required()
                ->regex('/^\d{4,8}$/')->validationMessages(['regex' => 'Enter the code as 4 to 8 digits.']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('rate_bp')->label('GST')->formatStateUsing(fn (?int $state) => $state === null ? 'Not set' : rtrim(rtrim(number_format($state / 100, 2), '0'), '.').'%')->placeholder('Not set'),
                TextColumn::make('hsn_sac')->label('Code')->placeholder('Not set'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTaxCategories::route('/'),
            'create' => CreateTaxCategory::route('/create'),
            'edit' => EditTaxCategory::route('/{record}/edit'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toStored(array $data): array
    {
        $data['rate_bp'] = (int) round(((float) $data['rate_percent']) * 100);
        unset($data['rate_percent']);

        return $data;
    }
}
