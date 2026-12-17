<?php

use App\Filament\Pages\ClubDetails;
use App\Filament\Resources\TaxCategories\Pages\EditTaxCategory;
use App\Filament\Resources\TaxCategories\Pages\ListTaxCategories;
use App\Models\Activity;
use App\Models\Club;
use App\Models\TaxCategory;
use App\Models\User;
use App\Sync\SyncRow;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

it('shows what the counter still needs before it can take payment', function () {
    owner();
    Club::current()->update(['gstin' => null]);
    TaxCategory::where('name', 'Café food and drinks')->update(['hsn_sac' => null]);

    expect(Club::current()->paymentChecklist())->toBe([
        'GST details' => false,
        'Rate and code for Table and gaming time' => true,
        'Rate and code for Café food and drinks' => false,
    ]);
    $this->get('/admin/club-details')->assertOk()
        ->assertSee('GST details')->assertSee('Rate and code for Café food and drinks');
});

it('saves the club and GST details, and checks the GSTIN', function () {
    $owner = owner();

    Livewire::test(ClubDetails::class)->fillForm(['gstin' => '27AAAAA0000A1Z'])
        ->call('save')->assertHasFormErrors(['gstin']);
    Livewire::test(ClubDetails::class)
        ->fillForm(['gstin' => '27aaaaa0000a1z5', 'legal_name' => 'Six Pocket LLP', 'whatsapp' => '98765 43210'])
        ->call('save')->assertHasNoFormErrors();

    expect(Club::current()->fresh())->legal_name->toBe('Six Pocket LLP')->gstin->toBe('27AAAAA0000A1Z5')->whatsapp->toBe('919876543210');
    expect(Activity::latest('created_at')->first())->action->toBe('club.changed')->user_id->toBe($owner->id);
});

it('refuses an invoice prefix longer than 4 characters', function () {
    owner();

    Livewire::test(ClubDetails::class)->fillForm(['invoice_prefix' => 'SIX-P'])
        ->call('save')->assertHasFormErrors(['invoice_prefix']);
});

it('lets the owner set a tax category rate and code', function () {
    owner();
    $category = TaxCategory::where('name', 'Table and gaming time')->first();

    Livewire::test(EditTaxCategory::class, ['record' => $category->getRouteKey()])
        ->fillForm(['rate_percent' => 18, 'hsn_sac' => '999692'])
        ->call('save')->assertHasNoFormErrors();
    expect($category->fresh())->rate_bp->toBe(1800)->hsn_sac->toBe('999692');

    Livewire::test(EditTaxCategory::class, ['record' => $category->getRouteKey()])
        ->fillForm(['rate_percent' => 30])
        ->call('save')->assertHasFormErrors(['rate_percent']);
});

it('offers delete only for a tax category nothing uses', function () {
    owner();
    $unused = TaxCategory::create(['club_id' => Club::current()->id, 'name' => 'Merchandise']);

    Livewire::test(ListTaxCategories::class)
        ->assertActionHidden(TestAction::make('delete')->table(TaxCategory::where('name', 'Table and gaming time')->first()))
        ->assertActionVisible(TestAction::make('delete')->table($unused));
});

it('keeps this year\'s invoice prefix when the owner changes it', function () {
    paidBill();
    Club::current()->update(['invoice_prefix' => 'TSP']);

    expect(nextPaidBill()->invoice_number)->toBe('SP1/2627/000002');

    Carbon::setTestNow(ist('2027-04-01 12:00'));
    expect(nextPaidBill()->invoice_number)->toBe('TSP/2728/000001');
});

it('keeps the prefix of an invoice counter the club PC sends', function () {
    launchClub();

    SyncRow::apply('invoice_counters', [
        'id' => 99, 'club_id' => Club::current()->id, 'financial_year' => '2627', 'prefix' => 'PC1',
        'last_number' => 4, 'created_at' => now(), 'updated_at' => now(),
    ], true);

    expect(DB::table('invoice_counters')->where('financial_year', '2627')->value('prefix'))->toBe('PC1');
});

it('keeps staff out of the tax categories', function () {
    $this->actingAs(User::factory()->staff(readyClub())->create())
        ->get('/admin/tax-categories')->assertForbidden();
});
