<?php

use App\Filament\Resources\ExpenseCategories\Pages\CreateExpenseCategory;
use App\Filament\Resources\ExpenseCategories\Pages\ListExpenseCategories;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Hub\ApplyPush;
use App\Hub\RefusedRow;
use App\Models\Activity;
use App\Models\Club;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\OutboxEntry;
use App\Models\SyncChange;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\InProcessTransport;

beforeEach(fn () => Carbon::setTestNow(ist('2026-12-10 15:00')));

it('seeds the seven categories', function () {
    launchClub();

    expect(ExpenseCategory::where('club_id', Club::current()->id)->orderBy('sort')->pluck('name')->all())
        ->toBe(['Rent', 'Electricity', 'Salaries', 'Café supplies', 'Repairs', 'Cleaning', 'Other']);
});

it('records an expense with a receipt photo', function () {
    Storage::fake('public');
    $owner = owner();

    Livewire::test(CreateExpense::class)
        ->fillForm([
            'spent_on' => '2026-12-10', 'expense_category_id' => category('Electricity')->id,
            'rupees' => 4200, 'method' => 'bank', 'note' => 'MSEB December',
            'photo_path' => UploadedFile::fake()->image('bill.jpg', 1200, 1600),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $expense = Expense::first();
    expect($expense)->amount_paise->toBe(420000)->source->toBe('panel')->recorded_by->toBe($owner->id)
        ->method->toBe('bank')->spent_on->format('Y-m-d')->toBe('2026-12-10')
        ->and($expense->photo_path)->toStartWith('receipts/')->toEndWith('.webp')
        ->and(Activity::where('action', 'expense.added')->exists())->toBeTrue();
});

it('refuses a zero amount and a future date', function () {
    owner();

    Livewire::test(CreateExpense::class)
        ->fillForm(['spent_on' => '2026-12-11', 'expense_category_id' => category('Rent')->id, 'rupees' => 0, 'method' => 'cash'])
        ->call('create')
        ->assertHasFormErrors(['rupees', 'spent_on']);
});

it('keeps panel expenses on the website', function () {
    owner();
    giveClubAPc();

    Livewire::test(CreateExpense::class)
        ->fillForm(['spent_on' => '2026-12-10', 'expense_category_id' => category('Rent')->id, 'rupees' => 30000, 'method' => 'bank'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Expense::count())->toBe(1)
        ->and(SyncChange::where('table_name', 'expenses')->count())->toBe(0);
});

it('shows counter paid-outs read-only, with the total at the top', function () {
    owner();
    $counter = Expense::factory()->counter()->create(['amount_paise' => 15000, 'note' => 'Milk']);
    $panel = Expense::factory()->create(['amount_paise' => 400000]);

    Livewire::test(ListExpenses::class)
        ->assertCanSeeTableRecords([$counter, $panel])
        ->assertActionHidden(TestAction::make('edit')->table($counter))
        ->assertActionHidden(TestAction::make('delete')->table($counter))
        ->assertActionVisible(TestAction::make('edit')->table($panel))
        ->assertSee('₹4,150');

    Livewire::test(EditExpense::class, ['record' => $counter->getRouteKey()])->assertForbidden();
});

it('filters by where it was recorded, and the total follows', function () {
    owner();
    $counter = Expense::factory()->counter()->create(['amount_paise' => 15000]);
    $panel = Expense::factory()->create(['amount_paise' => 400000]);

    Livewire::test(ListExpenses::class)
        ->filterTable('source', 'counter')
        ->assertCanSeeTableRecords([$counter])
        ->assertCanNotSeeTableRecords([$panel])
        ->assertSee('₹150');
});

it('hides a category in use instead of deleting it', function () {
    owner();
    Expense::factory()->create(['expense_category_id' => category('Rent')->id]);

    Livewire::test(ListExpenseCategories::class)
        ->assertActionHidden(TestAction::make('delete')->table(category('Rent')))
        ->assertActionVisible(TestAction::make('delete')->table(category('Other')));
});

it('leaves hidden categories out of a new expense', function () {
    owner();
    category('Repairs')->update(['hidden' => true]);

    Livewire::test(CreateExpense::class)
        ->fillForm(['spent_on' => '2026-12-10', 'expense_category_id' => category('Repairs')->id, 'rupees' => 500, 'method' => 'cash'])
        ->call('create')
        ->assertHasFormErrors(['expense_category_id']);
});

it('adds a category', function () {
    owner();

    Livewire::test(CreateExpenseCategory::class)->fillForm(['name' => 'Gas'])->call('create')->assertHasNoFormErrors();

    expect(ExpenseCategory::where('name', 'Gas')->value('club_id'))->toBe(Club::current()->id);
});

/**
 * A paid-out as the PC would send it.
 *
 * @param  array<string, mixed>  $set
 * @return array<string, mixed>
 */
function paidOutRow(array $set = []): array
{
    $staff = User::whereHas('clubs')->first() ?? User::factory()->staff(Club::current())->create();

    return $set + [
        'id' => (string) Str::ulid(), 'club_id' => Club::current()->id,
        'expense_category_id' => category('Café supplies')->id, 'spent_on' => '2026-12-10',
        'amount_paise' => 15000, 'method' => 'cash', 'note' => 'Milk', 'photo_path' => null,
        'recorded_by' => $staff->id, 'source' => 'counter',
        'created_at' => '2026-12-10 15:00:00', 'updated_at' => '2026-12-10 15:00:00',
    ];
}

it('refuses a paid-out for another club from the PC', function () {
    $hub = giveClubAPc(launchClub());
    $other = Club::factory()->create();
    $row = paidOutRow(['club_id' => $other->id]);

    expect(fn () => app(ApplyPush::class)->handle($hub, [['id' => 1, 'table_name' => 'expenses', 'row_id' => $row['id'], 'op' => 'upsert', 'row' => $row]]))
        ->toThrow(RefusedRow::class, 'belongs to another club');
    expect(Expense::count())->toBe(0);
});

it('refuses a PC row that would overwrite or delete a panel expense', function () {
    $hub = giveClubAPc(launchClub());
    $panel = Expense::factory()->create();

    $overwrite = paidOutRow(['id' => $panel->id]);
    expect(fn () => app(ApplyPush::class)->handle($hub, [['id' => 1, 'table_name' => 'expenses', 'row_id' => $panel->id, 'op' => 'upsert', 'row' => $overwrite]]))
        ->toThrow(RefusedRow::class)
        ->and(fn () => app(ApplyPush::class)->handle($hub, [['id' => 2, 'table_name' => 'expenses', 'row_id' => $panel->id, 'op' => 'delete', 'row' => null]]))
        ->toThrow(RefusedRow::class, 'owner pages')
        ->and(fn () => app(ApplyPush::class)->handle($hub, [['id' => 3, 'table_name' => 'expenses', 'row_id' => ($row = paidOutRow(['source' => 'panel']))['id'], 'op' => 'upsert', 'row' => $row]]))
        ->toThrow(RefusedRow::class);

    expect($panel->fresh())->not->toBeNull()->source->toBe('panel');
});

it('accepts a paid-out and its undo from the PC', function () {
    $hub = giveClubAPc(launchClub());
    $row = paidOutRow();

    app(ApplyPush::class)->handle($hub, [['id' => 1, 'table_name' => 'expenses', 'row_id' => $row['id'], 'op' => 'upsert', 'row' => $row]]);
    expect(Expense::find($row['id']))->amount_paise->toBe(15000)->source->toBe('counter');

    app(ApplyPush::class)->handle($hub, [['id' => 2, 'table_name' => 'expenses', 'row_id' => $row['id'], 'op' => 'delete', 'row' => null]]);
    expect(Expense::find($row['id']))->toBeNull();
});

it('sends counter paid-outs up from the PC', function () {
    useHubDatabase();
    $staff = pairedPc(new InProcessTransport);

    $id = onHub(fn () => Expense::create([
        'club_id' => Club::current()->id, 'expense_category_id' => category('Café supplies')->id,
        'spent_on' => '2026-12-10', 'amount_paise' => 15000, 'method' => 'cash', 'note' => 'Milk',
        'recorded_by' => $staff->id, 'source' => 'counter',
    ])->id);
    expect(onHub(fn () => OutboxEntry::where('table_name', 'expenses')->count()))->toBe(1);

    syncPc();

    expect(onCloud(fn () => Expense::find($id)))->not->toBeNull()->note->toBe('Milk');
});

it('sends expense categories down', function () {
    useHubDatabase();
    pairedPc(new InProcessTransport);

    onCloud(function () {
        owner();
        Livewire::test(CreateExpenseCategory::class)->fillForm(['name' => 'Gas'])->call('create')->assertHasNoFormErrors();
    });
    syncPc();

    expect(onHub(fn () => ExpenseCategory::where('name', 'Gas')->exists()))->toBeTrue()
        ->and(onHub(fn () => ExpenseCategory::count()))->toBe(8);
});

it('clears old, sent paid-outs off the PC', function () {
    launchClub();
    config(['sixpocket.mode' => 'hub']);
    $old = Expense::factory()->counter()->create(['spent_on' => '2026-09-01', 'created_at' => ist('2026-09-01 15:00')]);
    $waiting = Expense::factory()->counter()->create(['spent_on' => '2026-09-01', 'created_at' => ist('2026-09-01 15:00')]);
    $recent = Expense::factory()->counter()->create(['spent_on' => '2026-12-01', 'created_at' => ist('2026-12-01 15:00')]);
    OutboxEntry::where('row_id', '!=', $waiting->id)->delete();

    $this->artisan('sixpocket:hub-prune')->assertSuccessful();

    expect(Expense::find($old->id))->toBeNull()
        ->and(Expense::find($waiting->id))->not->toBeNull()
        ->and(Expense::find($recent->id))->not->toBeNull();
});
