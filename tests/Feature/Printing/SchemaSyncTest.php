<?php

use App\Counter\AddMenuItem;
use App\Counter\OpenCafeBill;
use App\Filament\Resources\MenuCategories\Pages\EditMenuCategory;
use App\Models\BillLine;
use App\Models\Club;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\InProcessTransport;

beforeEach(function () {
    Carbon::setTestNow(ist('2026-12-10 15:00'));
});

test('what has gone to the kitchen travels to the website with its line', function () {
    useHubDatabase();
    $staff = pairedPc(new InProcessTransport);
    onCloud(fn () => menuItem(Club::current(), 'Masala chai', 30));
    syncPc();

    onHub(function () use ($staff) {
        $bill = app(OpenCafeBill::class)->handle(Club::current(), $staff);
        app(AddMenuItem::class)->handle($bill, MenuItem::firstOrFail(), $staff);
        BillLine::firstOrFail()->update(['sent_qty' => 1]);
    });
    syncPc();

    expect(onCloud(fn () => (int) DB::table('bill_lines')->value('sent_qty')))->toBe(1);
});

test('a category switched off on the website is off on the club PC', function () {
    useHubDatabase();
    pairedPc(new InProcessTransport);
    onCloud(fn () => menuItem(Club::current(), 'Water', 20));
    syncPc();
    expect(onHub(fn () => MenuCategory::firstOrFail()->kitchen))->toBeTrue();

    onCloud(fn () => MenuCategory::firstOrFail()->update(['kitchen' => false]));
    syncPc();

    expect(onHub(fn () => MenuCategory::firstOrFail()->kitchen))->toBeFalse();
});

test('the owner switches a category off the kitchen', function () {
    menuItem(launchClub(), 'Water', 20);
    $category = MenuCategory::firstOrFail();

    owner();

    Livewire::test(EditMenuCategory::class, ['record' => $category->getKey()])
        ->fillForm(['kitchen' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($category->fresh()->kitchen)->toBeFalse();
});
