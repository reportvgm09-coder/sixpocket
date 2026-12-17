<?php

namespace App\Filament\Resources\MenuItems;

use App\Filament\Resources\MenuItems\Pages\CreateMenuItem;
use App\Filament\Resources\MenuItems\Pages\EditMenuItem;
use App\Filament\Resources\MenuItems\Pages\ListMenuItems;
use App\Filament\Resources\OwnerResource;
use App\Models\Activity;
use App\Models\Club;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Support\Money;
use App\Support\Photos;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Café items (admin design, 9.7). Prices are entered in rupees and stored in
 * paise. An item that has been sold is hidden, never deleted.
 */
class MenuItemResource extends OwnerResource
{
    protected static ?string $model = MenuItem::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Club';

    protected static ?string $navigationLabel = 'Café menu';

    protected static ?string $modelLabel = 'menu item';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        $club = Club::current();

        return $schema->components([
            Section::make()->columns(2)->schema([
                Select::make('menu_category_id')->label('Category')->required()
                    ->options(fn () => MenuCategory::where('club_id', $club->id)->orderBy('sort')->orderBy('id')->pluck('name', 'id'))
                    ->helperText('Add categories under Café menu → Categories.'),
                TextInput::make('name')->required()->maxLength(60),
                Textarea::make('description')->maxLength(160)->rows(2)->columnSpanFull(),
                TextInput::make('rupees')->label('Price (₹, GST included)')->required()->integer()
                    ->minValue(1)->maxValue(100000)
                    ->validationMessages(['min' => 'Enter a price above zero.']),
                Select::make('veg')->label('Veg or non-veg')
                    ->options(['veg' => 'Veg', 'non_veg' => 'Non-veg'])->placeholder('Don’t show'),
                FileUpload::make('photo_path')->label('Photo')->image()->disk('public')
                    ->maxSize(10240)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => Photos::store($file, 'menu'))
                    ->helperText('Shown on the website only. Resized to 800 px wide.')
                    ->columnSpanFull(),
                Toggle::make('available')->label('Available today')->default(true)
                    ->helperText('Off: the counter can’t add it, and the website marks it “Not available today”.'),
                Toggle::make('on_website')->label('Show on the website')->default(true),
                Select::make('tax_category_id')->label('Tax category')
                    ->options(fn () => $club->taxCategories()->pluck('name', 'id'))
                    ->placeholder('Same as its category'),
                TextInput::make('sort')->label('Order')->integer()->minValue(0)->maxValue(9999)->default(0)
                    ->helperText('Lower numbers come first.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                ImageColumn::make('photo_path')->label('')->disk('public')->square()->imageSize(44),
                TextColumn::make('name')->searchable()->description(fn (MenuItem $item) => $item->category?->name),
                TextColumn::make('price_paise')->label('Price')->formatStateUsing(fn (int $state) => Money::format($state)),
                ToggleColumn::make('available')->label('Today')
                    ->afterStateUpdated(fn (MenuItem $record) => Activity::record('menu_item.changed', $record, auth()->user(), ['fields' => ['available']])),
                ToggleColumn::make('on_website')->label('Website')
                    ->afterStateUpdated(fn (MenuItem $record) => Activity::record('menu_item.changed', $record, auth()->user(), ['fields' => ['on_website']])),
            ])
            ->filters([
                SelectFilter::make('menu_category_id')->label('Category')
                    ->options(fn () => MenuCategory::where('club_id', Club::current()->id)->pluck('name', 'id')),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('hide')->label('Hide')->icon('heroicon-o-eye-slash')->color('gray')
                    ->visible(fn (MenuItem $record) => $record->inUse() && ($record->available || $record->on_website))
                    ->requiresConfirmation()
                    ->modalHeading(fn (MenuItem $record) => 'Hide '.$record->name.'?')
                    ->modalDescription('It has been sold, so it stays on old bills. Hiding it takes it off the counter and the website.')
                    ->action(function (MenuItem $record) {
                        $record->update(['available' => false, 'on_website' => false]);
                        Activity::record('menu_item.hidden', $record, auth()->user());
                    }),
                DeleteAction::make()->after(fn (MenuItem $record) => Activity::record('menu_item.deleted', $record, auth()->user())),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenuItems::route('/'),
            'create' => CreateMenuItem::route('/create'),
            'edit' => EditMenuItem::route('/{record}/edit'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toStored(array $data): array
    {
        $data['price_paise'] = (int) $data['rupees'] * 100;
        $data['veg'] = match ($data['veg'] ?? null) {
            'veg' => true,
            'non_veg' => false,
            default => null,
        };
        $data['sort'] = (int) ($data['sort'] ?? 0);
        unset($data['rupees']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toForm(array $data): array
    {
        $data['rupees'] = intdiv((int) $data['price_paise'], 100);
        $data['veg'] = match ($data['veg']) {
            true => 'veg',
            false => 'non_veg',
            default => null,
        };

        return $data;
    }
}
