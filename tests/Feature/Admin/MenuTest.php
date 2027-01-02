<?php

use App\Filament\Resources\MenuCategories\Pages\ListMenuCategories;
use App\Filament\Resources\MenuItems\Pages\CreateMenuItem;
use App\Filament\Resources\MenuItems\Pages\EditMenuItem;
use App\Filament\Resources\MenuItems\Pages\ListMenuItems;
use App\Models\Activity;
use App\Models\Club;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Support\Photos;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

it('adds an item with a photo, shown on the menu page', function () {
    Storage::fake('public');
    owner();
    $drinks = MenuCategory::create(['club_id' => Club::current()->id, 'name' => 'Drinks', 'tax_category_id' => Club::current()->taxCategories()->where('name', 'Café food and drinks')->value('id')]);

    Livewire::test(CreateMenuItem::class)
        ->fillForm([
            'menu_category_id' => $drinks->id, 'name' => 'Masala chai', 'rupees' => 30, 'veg' => 'veg',
            'available' => true, 'on_website' => true,
            'photo_path' => UploadedFile::fake()->image('chai.jpg', 1600, 1200),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $item = MenuItem::where('name', 'Masala chai')->first();
    expect($item)->price_paise->toBe(3000)->veg->toBeTrue()
        ->and($item->photo_path)->toEndWith('.webp');
    expect(array_slice(getimagesize(Storage::disk('public')->path($item->photo_path)), 0, 2))->toBe([800, 600]);
    $this->get('/menu')->assertSee('Masala chai')->assertSee(basename($item->photo_path));
    $this->get('/book')->assertSee(basename($item->photo_path));
});

it('shrinks a photo to 800 pixels wide as WebP, and leaves a small one its size', function () {
    Storage::fake('public');

    $big = Photos::store(UploadedFile::fake()->image('big.png', 2000, 1000), 'menu');
    $small = Photos::store(UploadedFile::fake()->image('small.jpg', 400, 300), 'menu');

    expect(array_slice(getimagesize(Storage::disk('public')->path($big)), 0, 2))->toBe([800, 400])
        ->and(getimagesize(Storage::disk('public')->path($small))['mime'])->toBe('image/webp')
        ->and(getimagesize(Storage::disk('public')->path($small))[0])->toBe(400);
});

it('hides an item instead of deleting it once it has been sold', function () {
    owner();
    $sold = menuItem(Club::current(), 'Club sandwich', 120);
    $new = menuItem(Club::current(), 'Cold coffee', 90);
    paidBillWith($sold);

    Livewire::test(ListMenuItems::class)
        ->assertActionHidden(TestAction::make('delete')->table($sold))
        ->assertActionVisible(TestAction::make('delete')->table($new))
        ->callAction(TestAction::make('hide')->table($sold));

    expect($sold->fresh())->available->toBeFalse()->on_website->toBeFalse();
});

it('marks an item not available today, and the counter stops offering it', function () {
    $owner = owner();
    $item = menuItem(Club::current(), 'Cold coffee', 90);

    Livewire::test(EditMenuItem::class, ['record' => $item->getRouteKey()])
        ->fillForm(['available' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($item->fresh()->available)->toBeFalse();
    expect(Activity::latest('created_at')->first())->action->toBe('menu_item.changed')->user_id->toBe($owner->id);
});

it('refuses a price of zero', function () {
    owner();
    $item = menuItem(Club::current(), 'Cold coffee', 90);

    Livewire::test(EditMenuItem::class, ['record' => $item->getRouteKey()])
        ->fillForm(['rupees' => 0])
        ->call('save')
        ->assertHasFormErrors(['rupees']);
});

it('keeps a category with items', function () {
    owner();
    $item = menuItem(Club::current(), 'Cold coffee', 90);
    $empty = MenuCategory::create(['club_id' => Club::current()->id, 'name' => 'Desserts', 'tax_category_id' => $item->category->tax_category_id]);

    Livewire::test(ListMenuCategories::class)
        ->assertActionHidden(TestAction::make('delete')->table($item->category))
        ->assertActionVisible(TestAction::make('delete')->table($empty));
});
