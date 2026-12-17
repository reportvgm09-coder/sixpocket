# Admin Panel Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The owner's pages at `/admin` on the website (setup, money, people and the club PC), plus
cash paid-outs, cash counts and owner-only bill cancelling on the counter.

**Architecture:** A Filament 5 panel in `cloud` mode only, reading the club's data and writing
setup data through Eloquent, so the existing `RecordsSync` sends changes down to the club PC.
Report figures come from small plain-PHP classes in `app/Reports` that add up stored bill-line and
payment figures; the panel pages only display them. New counter features follow the existing
pattern: an action class per operation in `app/Counter`, a thin method on the `Counter` Livewire
component, a sheet partial.

**Tech Stack:** PHP 8.3, Laravel 13.17+, Livewire 4.4, Filament ^5.0 (needs Livewire ≥ 4.4.9),
Pest 4, SQLite and MariaDB (tests), GD with WebP for photos.

**Spec:** `docs/superpowers/specs/2026-12-17-admin-panel-design.md`. Also read the local hub design
(`docs/superpowers/specs/2026-12-16-local-hub-design.md`, section 8) for who owns which data.

## Global Constraints

### Code and repository
- Branch `claude/zealous-meitner-pmgw9y`. Every commit message ends with the two trailer lines in
  the session's attribution reminder. No model names in commits or files.
- Before every commit: `./vendor/bin/pint --quiet`; after any CSS or JS change, `npm run build`.
- Suite: `./vendor/bin/pest`, green at the end of every task (the MariaDB-only locking test is
  skipped on SQLite).
- Never commit `.env`, `vendor/`, `node_modules/`, `public/build/`, `storage/app/public/*` or any
  `.sqlite` file.

### Behaviour
- The panel exists only in `cloud` mode. On the club PC, `/admin` is 404.
- Only the owner role reaches the panel: staff get 403, guests go to `/login`.
- The website never edits play sessions, bills, bill lines, payments, blocks, the activity log,
  counter paid-outs or cash counts that a PC sent. The panel shows them read-only.
- Setup rows that anything points at are never deleted: they are switched off or hidden. Delete
  is offered only when nothing points at the row.
- Every panel change is logged with `Activity::record()` and the owner as the actor.
- Reports add up stored figures (`bill_lines.taxable_paise`, `cgst_paise`, `sgst_paise`,
  `bills.total_paise`, `payments.amount_paise`); they never recompute tax from rates.
- Takings are paid bills only, grouped by **business day** (`OpeningHours::businessDate()` of
  `paid_at`). Cancelled bills are listed separately and never counted.
- Money is integer paise; time zone `Asia/Kolkata`.

### Copy (exact)
- 403 page text: `You don't have access to the owner pages.`
- PC freshness banner: `The club PC last sent its records at {7:42 PM}. Takings after that will appear when it's back online.`
- Counter Cash sheet heading: `Cash in the drawer`; buttons `Pay out cash`, `Count the cash`, `Undo`.
- Counter bill: button `Cancel bill`; invoice page stamp `Cancelled`.
- Expense categories seeded: `Rent`, `Electricity`, `Salaries`, `Café supplies`, `Repairs`, `Cleaning`, `Other`.
- Menu groups: `Today`, `Money`, `Club`, `People and devices`.

## Review Focus

1. **A bill paid at 12:30 AM** after a Wednesday evening belongs to Wednesday in the takings
   report, the GST report's range and the home page. (Task 12, Task 14)
2. **A split payment** (₹300 cash + ₹200 UPI on a ₹500 bill) counts once in takings and in both
   payment methods; the cash count expects only the ₹300. (Task 12, Task 10)
3. **A price changed while a table is playing:** the running table is billed at its starting rate.
   (Task 4)
4. **A staff login calling a panel action directly** (a Livewire request to an edit page, not just
   GET `/admin`) is refused. (Task 1)
5. **A cash count made on the PC while offline** keeps its expected, counted and period figures
   exactly when it reaches the website, even though later syncs bring more payments. (Task 10)

---

### Task 1: The Filament panel: owner-only, website-only, the club's look

**Files:**
- Modify: `composer.json`, `composer.lock` (`filament/filament:^5.0`)
- Create: `app/Providers/Filament/AdminPanelProvider.php` (registered in `bootstrap/providers.php`)
- Create: `app/Filament/Concerns/LogsChanges.php`
- Modify: `app/Models/User.php` (implements `Filament\Models\Contracts\FilamentUser`)
- Create: `resources/views/errors/403-admin.blade.php` only if Filament's 403 can't carry the copy;
  otherwise abort with the message
- Test: `tests/Feature/Admin/AdminAccessTest.php`

**Interfaces:**
- Produces:
  - Panel id `admin`, path `/admin`, navigation groups `Today`, `Money`, `Club`,
    `People and devices` in that order.
  - `User::canAccessPanel(Panel $panel): bool` — true only for `Role::Owner` in `Club::current()`
    and an active login.
  - Trait `App\Filament\Concerns\LogsChanges` for Create/Edit pages: `afterCreate()` records
    `"{$this->logName()}.added"`, `afterSave()` records `"{$this->logName()}.changed"` with the
    changed attribute names in `data.fields`; `protected function logName(): string` defaults to
    the model's snake-case basename (`rate`, `station`, `menu_item`…).
  - Test helpers in `tests/Pest.php`: `owner(): User` — an owner of `readyClub()`, signed in for
    the test (`test()->actingAs(...)`); `giveClubAPc(?Club $club = null, array $hub = []): Hub`
    moved here from `tests/Feature/Sync/RecordingTest.php`, with `$hub` overriding the Hub's
    columns (`last_seen_at`, `caught_up_at`, `pending`, `app_version`).

- [ ] **Step 1: Install Filament 5** (`composer require filament/filament:"^5.0" -W`, then
  `php artisan filament:install --panels`, panel id `admin`). Delete any generated login page usage.

- [ ] **Step 2: Write the failing tests**

```php
it('sends a guest to the sign-in page', fn () => $this->get('/admin')->assertRedirect('/login'));

it('lets the owner in', function () {
    owner();
    $this->get('/admin')->assertOk()->assertSee('Today')->assertSee('Money');
});

it('refuses staff with a plain message', function () {
    $this->actingAs(User::factory()->staff(readyClub())->create())
        ->get('/admin')->assertForbidden()->assertSee("You don't have access to the owner pages.");
});

it('refuses staff calling a panel page directly', function () {
    $staff = User::factory()->staff(readyClub())->create();
    Livewire::actingAs($staff)->test(\Filament\Pages\Dashboard::class)->assertForbidden();
});

it('signs out a switched-off owner', function () {
    $owner = owner();
    $owner->update(['active' => false]);
    $this->get('/admin')->assertRedirect('/login');
});

it('has no owner pages on the club PC', function () {
    pcState();
    $this->get('/admin')->assertNotFound();
});
```

- [ ] **Step 3: Run them to see them fail**

Run: `./vendor/bin/pest tests/Feature/Admin/AdminAccessTest.php`
Expected: FAIL (no `/admin`, no `owner()` helper).

- [ ] **Step 4: Implement**
  - Panel: `->path('admin')`, no `->login()`; guests redirect to `/login` (the app's existing guest
    redirect); `->middleware([...defaults, 'mode:cloud'])`; `->authMiddleware([Authenticate::class,
    'club.member'])`; `->colors(['primary' => Color::hex('#fa026b')])`, dark theme forced,
    brand name "The Six Pocket"; navigation groups as above; discover resources and pages in
    `app/Filament`.
  - `canAccessPanel()` as above; the 403 carries the copy.
  - `LogsChanges` uses `$this->record->getChanges()` minus `updated_at` for `fields`.

- [ ] **Step 5: Run the suite**

Run: `./vendor/bin/pest`
Expected: all pass.

- [ ] **Step 6: Commit** — "Owner pages: the Filament panel, owner-only and website-only"

---

### Task 2: Booking rules and the minimum charge in the database

**Files:**
- Create: migration `2026_12_17_000001_add_booking_rules_to_clubs.php`
- Modify: `app/Booking/BookingRules.php`, `app/Counter/SessionCharges.php`, `app/Counter/CounterBoard.php`,
  `app/Livewire/Counter.php` (the `config('sixpocket.booking.*')` reads), `config/sixpocket.php`
  (remove the moved keys)
- Create: `app/Filament/Pages/BookingRules.php` (+ view), group `Club`
- Test: `tests/Feature/Admin/BookingRulesPageTest.php`

**Interfaces:**
- Produces:
  - `clubs` columns, defaults equal to today's config: `window_days` 3, `staff_window_days` 30,
    `durations` json `[60,90,120,180]`, `min_minutes` 60, `max_upcoming_per_phone` 2,
    `grace_minutes` 15, `walkin_hold_minutes` 60, `billing_minimum_minutes` 30.
  - `BookingRules::current()` reads them from `Club::current()`; `step_minutes` (30),
    `soon_minutes` (60) and `counter_due_minutes` (30) stay in config.
  - `BookingRules` gains `public int $billingMinimumMinutes`; `SessionCharges::lines()` uses it in
    place of `config('sixpocket.billing_minimum_minutes')` (a booking's own length still wins when
    longer).

- [ ] **Step 1: Write the failing tests**

```php
it('starts with the rules the club has today', function () {
    readyClub();
    expect(BookingRules::current())->windowDays->toBe(3)->durations->toBe([60, 90, 120, 180])
        ->graceMinutes->toBe(15)->billingMinimumMinutes->toBe(30);
});

it('lets the owner change the rules, and customers see the new window', function () {
    owner();
    Livewire::test(BookingRulesPage::class)
        ->fillForm(['window_days' => 5, 'durations' => [60, 120], 'min_minutes' => 60, 'grace_minutes' => 10])
        ->call('save')->assertHasNoFormErrors();
    expect(BookingRules::current())->windowDays->toBe(5)->durations->toBe([60, 120])->graceMinutes->toBe(10);
    expect(count(OpeningHours::bookableDates(Club::current(), now(), 5)))->toBe(5);
});

it('refuses a shortest booking that no length offers', function () {
    owner();
    Livewire::test(BookingRulesPage::class)->fillForm(['durations' => [90, 120], 'min_minutes' => 60])
        ->call('save')->assertHasFormErrors(['min_minutes']);
});

it('bills a walk-in at the new minimum', function () {
    readyClub()->update(['billing_minimum_minutes' => 60]);
    // a 20-minute walk-in on Pool 1 (₹180/h) is charged one hour
    $session = walkInAt(station('Pool 1'), '2026-12-10 19:00');
    $lines = SessionCharges::lines($session, ist('2026-12-10 19:20'));
    expect(array_sum(array_column($lines, 'amount_paise')))->toBe(18000);
});

it('sends changed rules to the club PC', function () {
    owner(); giveClubAPc();
    Livewire::test(BookingRulesPage::class)->fillForm(['grace_minutes' => 20])->call('save');
    expect(SyncChange::where('table_name', 'clubs')->exists())->toBeTrue();
});
```

- [ ] **Step 2: Run, expect FAIL** (`./vendor/bin/pest tests/Feature/Admin/BookingRulesPageTest.php`).
- [ ] **Step 3: Implement** the migration, `BookingRules::current()` from the club, the reads in
  `CounterBoard`, `Counter` and `SessionCharges`, and the page: fields for each rule, durations as
  checkboxes of 30, 60, 90, 120, 150, 180, 240; validation: all positive, window 1–14,
  staff window 1–60, min_minutes in durations. The page saves through `Club::save()` and logs
  `booking_rules.changed` (Task 1 trait or a direct `Activity::record`).
- [ ] **Step 4: Run the suite** (`./vendor/bin/pest`), expect all pass.
- [ ] **Step 5: Commit** — "Owner pages: booking rules and the minimum charge"

---

### Task 3: Club & GST details, tax categories, invoice prefix per financial year

**Files:**
- Create: `app/Filament/Pages/ClubDetails.php` (+ view), group `Club`
- Create: `app/Filament/Resources/TaxCategories/*` (list, create, edit; no delete)
- Create: migration `2026_12_17_000002_add_prefix_to_invoice_counters.php`
- Modify: `app/Billing/InvoiceNumbers.php`, `app/Models/Club.php` (`paymentChecklist()`)
- Test: `tests/Feature/Admin/ClubDetailsTest.php`

**Interfaces:**
- Produces:
  - `Club::paymentChecklist(): array<string, bool>` — keys `GST details` and one per tax
    category `"Rate and code for {name}"`; built from `missingGstDetails()` plus each category's
    `rate_bp` and `hsn_sac`.
  - `invoice_counters.prefix` (string 4, nullable), set when a financial year's counter row is
    created; numbers use the row's prefix, falling back to the club's.

- [ ] **Step 1: Write the failing tests**

```php
it('shows what the counter still needs before it can take payment', function () {
    owner(); Club::current()->update(['gstin' => null]);
    $this->get('/admin/club-details')->assertSee('GST details')->assertSee('Rate and code for Table and gaming time');
});

it('saves the club and GST details and checks the GSTIN', function () {
    owner();
    Livewire::test(ClubDetails::class)->fillForm(['gstin' => '27AAAAA0000A1Z'])->call('save')->assertHasFormErrors(['gstin']);
    Livewire::test(ClubDetails::class)->fillForm(['gstin' => '27AAAAA0000A1Z5', 'legal_name' => 'Six Pocket LLP'])
        ->call('save')->assertHasNoFormErrors();
    expect(Club::current()->fresh()->legal_name)->toBe('Six Pocket LLP');
});

it('lets the owner set a tax category rate and code', function () {
    owner(); $cat = TaxCategory::first();
    Livewire::test(EditTaxCategory::class, ['record' => $cat->id])
        ->fillForm(['rate_percent' => 18, 'hsn_sac' => '999692'])->call('save')->assertHasNoFormErrors();
    expect($cat->fresh())->rate_bp->toBe(1800)->hsn_sac->toBe('999692');
});

it('keeps this year\'s invoice prefix when the owner changes it', function () {
    paidBill();
    Club::current()->update(['invoice_prefix' => 'TSP']);
    expect(nextPaidBill()->invoice_number)->toStartWith('SP1/2627/');
    Carbon::setTestNow(ist('2027-04-01 12:00'));
    expect(nextPaidBill()->invoice_number)->toBe('TSP/2728/000001');
});
```

Move the file-local `paidBill()` from `tests/Feature/InvoicePageTest.php` into `tests/Pest.php` as
`paidBill(?Station $station = null, int $minutes = 72, array $payments = ['cash' => 50000], ?CarbonInterface $paidAt = null): Bill`
(built with the real `StartSession`, `AddMenuItem`, `ApplyDiscount`, `StopSession` and `PayBill`)
and add `nextPaidBill(): Bill` (a ₹120 café bill paid in cash now). Later tasks use both.

- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** GST rate field shows percent (0–28, steps of 0.25) and stores basis
  points; GSTIN uses the counter's existing GSTIN rule; invoice prefix 1–4 letters/digits with the
  helper text "A new prefix starts with the next financial year's first invoice." Club details
  also hold name, address, phone, WhatsApp, Maps link, hours text (whatever columns exist; add
  `hours_text` nullable if missing). The invoice-counter migration fills `prefix` for existing
  rows from their club. The PC creates its own counter rows (from the synced club's prefix), and
  the row goes up with `prefix` like its other columns. Tax categories offer delete only when no
  rate, menu category, menu item, segment or bill line points at them.
- [ ] **Step 4: Run the suite**, expect all pass.
- [ ] **Step 5: Commit** — "Owner pages: club and GST details, tax categories"

---

### Task 4: Prices and tables

**Files:**
- Create: `app/Filament/Resources/Rates/*` (list and edit only), `app/Filament/Resources/Stations/*`
- Create: `resources/views/filament/map-preview.blade.php` (an SVG of the floor, the edited table
  highlighted, fed by the form's live state)
- Test: `tests/Feature/Admin/PricesAndTablesTest.php`

**Interfaces:**
- Consumes: `LogsChanges` (Task 1).
- Produces: `Station::inUse(): bool` — true when any booking or play session points at it.

- [ ] **Step 1: Write the failing tests**

```php
it('changes a price for tables started after the change', function () {
    owner();
    $running = walkInAt(station('Snooker 1'), now()->subMinutes(30)->format('Y-m-d H:i'));
    Livewire::test(EditRate::class, ['record' => Rate::where('game', 'snooker')->first()->id])
        ->fillForm(['rupees_per_hour' => 400])->call('save')->assertHasNoFormErrors();
    expect($running->segments()->first()->rate_paise_per_hour)->toBe(36000);
    $this->get('/')->assertSee('₹400');
});

it('refuses a price of zero', function () {
    owner();
    Livewire::test(EditRate::class, ['record' => Rate::first()->id])->fillForm(['rupees_per_hour' => 0])
        ->call('save')->assertHasFormErrors(['rupees_per_hour']);
});

it('moves a table on the map', function () {
    owner(); $s = station('Pool 2');
    Livewire::test(EditStation::class, ['record' => $s->id])->fillForm(['map_x' => 40, 'label_side' => 'bottom'])
        ->call('save')->assertHasNoFormErrors()->assertSee('data-map-preview', false);
    expect($s->fresh())->map_x->toBe(40)->label_side->toBe('bottom');
});

it('lists upcoming bookings when switching a table off, and keeps them', function () {
    owner(); $b = bookingAt(station('Pool 2'), '2026-12-11 18:00');
    Livewire::test(EditStation::class, ['record' => station('Pool 2')->id])
        ->assertSee($b->code)->fillForm(['active' => false])->call('save');
    expect(station('Pool 2')->active)->toBeFalse()->and($b->fresh()->status)->toBe('booked');
});

it('offers delete only for a table nothing points at', function () {
    owner();
    bookingAt(station('Pool 2'), '2026-12-11 18:00');
    Livewire::test(ListStations::class)->assertActionHidden(TestAction::make('delete')->table(station('Pool 2')));
});

it('adds a table only for a game that has a price', function () {
    owner(); Rate::where('game', 'pool')->delete();
    Livewire::test(CreateStation::class)->fillForm(['name' => 'Pool 3', 'game' => 'pool', 'number' => 3])
        ->call('create')->assertHasFormErrors(['game']);
});

it('logs a price change with the owner as the actor', function () {
    $owner = owner();
    Livewire::test(EditRate::class, ['record' => Rate::where('game', 'pool')->first()->id])
        ->fillForm(['rupees_per_hour' => 200])->call('save');
    expect(Activity::latest('created_at')->first())->action->toBe('rate.changed')
        ->user_id->toBe($owner->id)->data->toMatchArray(['fields' => ['paise_per_hour']]);
});
```

- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** Rates list shows "Snooker", "Pool", "PS5 · 1 player",
  "PS5 · 2 players", price in rupees (stored as paise), tax category; no create or delete. Stations:
  name, game, number, active, map x/y/w/h (0–1000), rotation (0, 90, 180, 270), label side; a
  `ViewField` with the preview; the upcoming bookings (today onward, booked) shown on the edit page
  when the table is active. Both use `LogsChanges` (`rate`, `station`).
- [ ] **Step 4: Run the suite**, expect all pass.
- [ ] **Step 5: Commit** — "Owner pages: prices and tables"

---

### Task 5: Opening hours and special days

**Files:**
- Create: `app/Filament/Pages/OpeningHours.php` (+ view; seven weekday rows in one form),
  `app/Filament/Resources/SpecialDays/*`
- Create: `app/Booking/BookingsOutsideHours.php`
- Test: `tests/Feature/Admin/OpeningHoursTest.php`

**Interfaces:**
- Produces: `BookingsOutsideHours::for(Club $club, CarbonInterface $now): Collection<Booking>` —
  upcoming `booked` bookings whose time doesn't fit their day's hours (special day first, then
  weekday).

- [ ] **Step 1: Write the failing tests**

```php
it('saves weekday hours, including closing after midnight', function () {
    owner();
    Livewire::test(OpeningHoursPage::class)->fillForm(['days.4.opens_at' => '12:00', 'days.4.closes_at' => '02:00'])
        ->call('save')->assertHasNoFormErrors();
    expect(OpeningHours::forDate(Club::current(), ist('2026-12-10'))['closes']->format('Y-m-d H:i'))->toBe('2026-12-11 02:00');
});

it('refuses hours off the half hour', function () {
    owner();
    Livewire::test(OpeningHoursPage::class)->fillForm(['days.4.opens_at' => '12:10'])->call('save')
        ->assertHasFormErrors(['days.4.opens_at']);
});

it('lists bookings the new hours leave outside, without cancelling them', function () {
    owner(); $late = bookingAt(station('Snooker 1'), '2026-12-11 23:30');
    Livewire::test(OpeningHoursPage::class)->fillForm(['days.5.closes_at' => '23:00'])->call('save')
        ->assertSee($late->code);
    expect($late->fresh()->status)->toBe('booked');
});

it('closes the club on a special day and says why on the site', function () {
    owner();
    Livewire::test(CreateSpecialDay::class)->fillForm(['date' => '2026-12-12', 'closed' => true, 'note' => 'Closed for a private event'])
        ->call('create')->assertHasNoFormErrors();
    expect(OpeningHours::forDate(Club::current(), ist('2026-12-12')))->toBeNull();
});

it('refuses a special day in the past', function () {
    owner();
    Livewire::test(CreateSpecialDay::class)->fillForm(['date' => '2026-12-01', 'closed' => true])
        ->call('create')->assertHasFormErrors(['date']);
});
```

(`opening_hours.weekday` is 0 = Sunday, so Thursday 10 Dec is `days.4` and Friday is `days.5`;
the test clock is Thu 10 Dec 2026 as in the other suites. `forDate()` returns
`['opens' => …, 'closes' => …]` or null when closed.)

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement** (log `opening_hours.changed`,
  `special_day.added`/`changed`). - [ ] **Step 4: Run the suite**, expect all pass.
- [ ] **Step 5: Commit** — "Owner pages: opening hours and special days"

---

### Task 6: Café menu with photos

**Files:**
- Create: `app/Filament/Resources/MenuCategories/*`, `app/Filament/Resources/MenuItems/*`
- Create: `app/Support/Photos.php`
- Test: `tests/Feature/Admin/MenuTest.php`

**Interfaces:**
- Produces: `Photos::store(UploadedFile|TemporaryUploadedFile $file, string $folder): string` —
  resizes to at most 800 px wide, saves WebP (quality 80) on the `public` disk under `$folder`,
  returns the path. Used again by Task 9 for receipts.
- `MenuItem::inUse(): bool` (any bill line points at it); `MenuCategory::inUse()` (has items).

- [ ] **Step 1: Write the failing tests**

```php
it('adds an item with a photo, shown on the menu page', function () {
    Storage::fake('public'); owner();
    Livewire::test(CreateMenuItem::class)->fillForm([
        'menu_category_id' => MenuCategory::first()->id, 'name' => 'Masala chai', 'rupees' => 30,
        'veg' => true, 'photo' => UploadedFile::fake()->image('chai.jpg', 1600, 1200),
    ])->call('create')->assertHasNoFormErrors();
    $item = MenuItem::where('name', 'Masala chai')->first();
    expect($item->price_paise)->toBe(3000)->and($item->photo_path)->toEndWith('.webp');
    expect(getimagesize(Storage::disk('public')->path($item->photo_path))[0])->toBe(800);
    $this->get('/menu')->assertSee('Masala chai');
});

it('hides an item instead of deleting it once it has been sold', function () {
    owner(); $item = menuItem(Club::current(), 'Club sandwich', 120); paidBillWith($item);
    Livewire::test(ListMenuItems::class)->assertActionHidden(TestAction::make('delete')->table($item));
});

it('marks an item unavailable today, and the counter stops offering it', function () {
    owner(); $item = menuItem(Club::current(), 'Cold coffee', 90);
    Livewire::test(EditMenuItem::class, ['record' => $item->id])->fillForm(['available' => false])->call('save');
    expect($item->fresh()->available)->toBeFalse();
});
```

(`paidBillWith(MenuItem $item): Bill` — add to `tests/Pest.php`: a café bill with one of the item,
paid in cash.)

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement** (price in rupees, paise stored;
  optional tax category override; sort; `on_website`; log `menu_item.*`, `menu_category.*`).
- [ ] **Step 4: Run the suite**, expect all pass. - [ ] **Step 5: Commit** — "Owner pages: café menu"

---

### Task 7: Staff logins

**Files:**
- Create: `app/Filament/Resources/Staff/*` (model `User`, scoped to `Club::current()->users()`)
- Create: migration `2026_12_17_000003_add_signed_out_at_to_users.php`
- Create: `app/Auth/SignOutEverywhere.php`
- Modify: `app/Http/Middleware/EnsureClubMember.php` (end sessions begun before `signed_out_at`),
  the login listener that stores `signed_in_at` in the session, `app/Sync/SyncRow.php` (on applying
  a `users` row with a newer `signed_out_at`, set the local `remember_token` to a new random value)
- Test: `tests/Feature/Admin/StaffTest.php`

**Interfaces:**
- Produces:
  - `SignOutEverywhere::handle(User $user, User $by): void` — sets `signed_out_at = now()`, a new
    `remember_token`, logs `user.signed_out_everywhere`.
  - Session key `signed_in_at` (timestamp) set on every `Login` event.
  - Staff list column "Last active": latest `activity_log.created_at` by that user (the PC sends
    its log up); "—" if none. The spec says "last sign-in", but sign-ins on the PC never reach the
    website (users only travel down), so the last thing they did is the honest figure.
  - Mobile numbers are validated and stored like `/login` normalises them (`+91` and 10 digits).

- [ ] **Step 1: Write the failing tests**

```php
it('adds a staff login with a password the owner sets', function () {
    owner();
    Livewire::test(CreateStaff::class)->fillForm(['name' => 'Ravi', 'phone' => '98765 11111', 'role' => 'staff', 'password' => 'chalk-and-cue'])
        ->call('create')->assertHasNoFormErrors();
    $this->post('/logout');
    $this->post('/login', ['login' => '98765 11111', 'password' => 'chalk-and-cue'])->assertRedirect('/counter');
});

it('switches a login off', function () { /* active=false; next /counter request redirects to /login */ });

it('won\'t let the owner switch off or demote their own login', function () {
    $me = owner();
    Livewire::test(EditStaff::class, ['record' => $me->id])->fillForm(['active' => false])->call('save')->assertHasFormErrors(['active']);
    Livewire::test(EditStaff::class, ['record' => $me->id])->fillForm(['role' => 'staff'])->call('save')->assertHasFormErrors(['role']);
});

it('signs a login out everywhere, including "keep me signed in"', function () {
    $staff = User::factory()->staff(readyClub())->create();
    $this->post('/login', ['login' => $staff->phone, 'password' => 'password', 'remember' => 'on']);
    $cookie = /* the remember cookie from that response */;
    app(SignOutEverywhere::class)->handle($staff, owner());
    $this->get('/counter')->assertRedirect('/login');
    $this->withCookie(...$cookie)->get('/counter')->assertRedirect('/login');
});

it('signs the login out on the club PC too', function () {
    // pairedPc(); staff signs in on the PC with remember; owner signs them out everywhere on the website;
    // syncPc(); onHub: the next /counter request redirects to /login and the PC's remember_token changed
});

it('shows when a login was last active', function () { /* Activity by staff at 19:42 → list shows 10 Dec, 7:42 PM */ });
```

Write the four sketched tests in full in the same style before implementing.

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement** (mobile normalised like `/login`;
  password min 8; reset password action; role `staff` or `owner`; log `user.*`).
- [ ] **Step 4: Run the suite**, expect all pass. - [ ] **Step 5: Commit** — "Owner pages: staff logins"

---

### Task 8: Club PC page and activity log

**Files:**
- Create: `app/Filament/Pages/ClubPc.php` (+ view), group `People and devices`
- Create: migration `2026_12_17_000007_add_cursor_to_hubs.php` (`cursor` unsigned big integer,
  default 0)
- Modify: `app/Http/Controllers/Hub/SyncController.php` (store the cursor the PC sends on its hub)
- Create: `app/Filament/Resources/Activity/*` (list only, filters: date, login, action)
- Test: `tests/Feature/Admin/ClubPcPageTest.php`

**Interfaces:**
- Consumes: `IssuePairingCode::handle(Club, now, bool $force)`, `UnpairHub::handle(Club, now, bool $force)`,
  `HubException` messages (existing), `giveClubAPc()` (Task 1).
- Produces: `Hub::waitingForPc(): int` — `SyncChange` rows of the club with an id above
  `hubs.cursor` (setup changes the PC hasn't fetched yet).

- [ ] **Step 1: Write the failing tests**

```php
it('shows the PC\'s status', function () {
    owner(); giveClubAPc(null, ['last_seen_at' => now()->subSeconds(8), 'app_version' => '1.0.3', 'pending' => 2]);
    $this->get('/admin/club-pc')->assertSee('1.0.3')->assertSee('2 changes waiting to send');
});

it('says how many setup changes are waiting for the PC', function () {
    owner(); giveClubAPc();
    Rate::first()->update(['paise_per_hour' => 40000]);
    $this->get('/admin/club-pc')->assertSee('1 change waiting for the PC');
});

it('gives a pairing code', function () {
    owner();
    Livewire::test(ClubPc::class)->callAction('pair')->assertSee('Valid for 15 minutes');
    expect(HubPairingCode::count())->toBe(1);
});

it('warns before replacing a PC that may still have changes, then pairs on confirmation', function () {
    owner(); giveClubAPc(null, ['pending' => 3, 'last_seen_at' => now()]);
    Livewire::test(ClubPc::class)->callAction('pair')->assertSee('The old PC still has 3 changes to send. Pairing now loses them.');
    Livewire::test(ClubPc::class)->callAction('pair', ['force' => true]);
    expect(HubPairingCode::count())->toBe(1);
});

it('disconnects the PC so the website counter takes over', function () { /* callAction('disconnect', ['force' => true]); Club::current()->hasHub() false */ });

it('lists the activity log, newest first, read only', function () { /* two Activity rows; list shows both, the newer first, with the bill or booking each was about; no edit/delete actions */ });
```

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement** (link to the latest GitHub
  release `https://github.com/reportvgm09-coder/sixpocket/releases/latest`; steps text from
  `docs/club-pc-setup.md` section 3, short).
- [ ] **Step 4: Run the suite**, expect all pass. - [ ] **Step 5: Commit** — "Owner pages: club PC and activity log"

---

### Task 9: Expenses

**Files:**
- Create: migration `2026_12_17_000004_create_expense_tables.php` (`expense_categories` int id;
  `expenses` ULID), models `ExpenseCategory` (`RecordsSync`), `Expense` (`HasUlids`, `RecordsSync`)
- Modify: `app/Sync/SyncTables.php` (`expense_categories` in DOWN after `tax_categories`;
  `expenses` in UP), `app/Hub/ApplyPush.php` (PARENTS `expense_category_id`; USERS `recorded_by`;
  DELETABLE gains `expenses`, refusing a delete of a `source = panel` row),
  `app/Sync/SyncRecorder.php` (on the website, never record `expenses`), `ClubSetupSeeder`
  (the seven categories), hub-prune (expenses and cash counts older than 90 days, not in the outbox)
- Create: `app/Filament/Resources/Expenses/*`, `app/Filament/Resources/ExpenseCategories/*`
- Test: `tests/Feature/Admin/ExpensesTest.php`, additions to `tests/Feature/Sync/*`

**Interfaces:**
- Produces:
  - `ExpenseCategory` columns: `club_id`, `name`, `sort`, `hidden`.
  - `Expense` columns: `club_id`, `expense_category_id`, `spent_on` (date), `amount_paise`,
    `method` (`cash|upi|bank|card`), `note` (nullable for panel, required for counter),
    `photo_path`, `recorded_by`, `source` (`panel|counter`), timestamps. `Expense::METHODS`.
  - Panel expenses never travel; counter expenses go up.

- [ ] **Step 1: Write the failing tests**

```php
it('records an expense with a receipt photo', function () {
    Storage::fake('public'); $owner = owner();
    Livewire::test(CreateExpense::class)->fillForm(['spent_on' => '2026-12-10', 'expense_category_id' => category('Electricity')->id,
        'rupees' => 4200, 'method' => 'bank', 'photo' => UploadedFile::fake()->image('bill.jpg')])->call('create')->assertHasNoFormErrors();
    expect(Expense::first())->amount_paise->toBe(420000)->source->toBe('panel')->recorded_by->toBe($owner->id);
});

it('keeps panel expenses on the website', function () {
    giveClubAPc(); owner(); /* create one */ expect(SyncChange::where('table_name', 'expenses')->count())->toBe(0);
});

it('shows counter paid-outs read-only', function () {
    owner(); $e = Expense::factory()->counter()->create();
    Livewire::test(ListExpenses::class)->assertCanSeeTableRecords([$e])->assertActionHidden(TestAction::make('edit')->table($e));
});

it('hides a category in use instead of deleting it', function () {
    owner(); Expense::factory()->create(['expense_category_id' => category('Rent')->id]);
    Livewire::test(ListExpenseCategories::class)->assertActionHidden(TestAction::make('delete')->table(category('Rent')))
        ->assertActionVisible(TestAction::make('delete')->table(category('Other')));
});

it('refuses a paid-out for another club from the PC', function () {
    // ApplyPush with an expenses row whose club_id is another club → RefusedRow, nothing saved
});

it('sends counter paid-outs up and refuses a panel expense delete from the PC', function () {
    // pairedPc(InProcessTransport); onHub: Expense counter row → outbox; syncPc(); website has it.
    // ApplyPush with ['table_name' => 'expenses', 'op' => 'delete', 'row_id' => <panel expense id>] → RefusedRow
});

it('sends expense categories down', function () { /* owner adds "Gas"; syncPc(); onHub: ExpenseCategory "Gas" exists */ });
```

(`category(string $name): ExpenseCategory` and `Expense::factory()` with a `counter()` state —
add both.)

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement** (list filters: date range,
  category, source; totals in the header; uses `Photos::store($file, 'receipts')`).
- [ ] **Step 4: Run the suite**, expect all pass. - [ ] **Step 5: Commit** — "Owner pages: expenses"

---

### Task 10: Counter: pay out cash and count the cash

**Files:**
- Create: migration `2026_12_17_000005_create_cash_counts_table.php`, model `CashCount`
  (`HasUlids`, `RecordsSync`), `app/Counter/CashDrawer.php`, `app/Counter/PayOutCash.php`,
  `app/Counter/UndoPayOut.php`, `app/Counter/CountCash.php`
- Modify: `app/Sync/SyncTables.php` (`cash_counts` in UP), `app/Hub/ApplyPush.php` (USERS
  `counted_by`), `app/Livewire/Counter.php` (`openCash()`, `payOut()`, `undoPayOut(string $id)`,
  `countCash()`), `resources/views/livewire/counter.blade.php` (a `Cash` button in the top bar),
  new partial `resources/views/livewire/counter/cash-sheet.blade.php`, `resources/css/counter.css`
- Test: `tests/Feature/Counter/CashTest.php`, `tests/Feature/Hub/CashOnPcTest.php`

**Interfaces:**
- Produces:
  - `CashDrawer::now(Club $club, CarbonInterface $now): array{since: ?CarbonImmutable, float_paise: int, cash_in_paise: int, paid_out_paise: int, expected_paise: int, paid_outs: Collection<Expense>}`
    — since the latest cash count (or ever); cash in = `payments.method = cash` with `created_at`
    after `since`, whatever the bill's status (a cancelled bill's cash is still in the drawer until
    a refund is paid out); paid out = counter expenses with `created_at` after `since`.
  - `PayOutCash::handle(Club $club, int $paise, int $categoryId, string $note, User $by): Expense`
    (method cash, source counter, `spent_on` = business date).
  - `UndoPayOut::handle(Expense $e, User $by, CarbonInterface $now): void` — only the recorder,
    within 10 minutes, else `CounterException('Only a paid-out you recorded in the last 10 minutes can be undone.')`.
  - `CountCash::handle(Club $club, int $countedPaise, int $leftPaise, ?string $note, User $by, CarbonInterface $now): CashCount`
    — stores `since_at`, `float_paise`, `cash_in_paise`, `paid_out_paise`, `expected_paise`,
    `counted_paise`, `left_paise`, `counted_at`, `counted_by`, `note`; `left ≤ counted`.

- [ ] **Step 1: Write the failing tests**

```php
it('works out the cash that should be in the drawer', function () {
    $staff = User::factory()->staff(readyClub())->create();
    app(CountCash::class)->handle(Club::current(), 250000, 200000, null, $staff, ist('2026-12-10 16:00')); // ₹2,000 left
    Carbon::setTestNow(ist('2026-12-10 18:00'));
    paidBill(payments: ['cash' => 30000, 'upi' => 20000]); // a ₹500 bill split
    app(PayOutCash::class)->handle(Club::current(), 3500, category('Café supplies')->id, 'Milk', $staff);
    expect(CashDrawer::now(Club::current(), now()))->float_paise->toBe(200000)->cash_in_paise->toBe(30000)
        ->paid_out_paise->toBe(3500)->expected_paise->toBe(226500);
});

it('counts the cash and keeps the figures it was counted against', function () {
    // after the above, CountCash counted 222500, left 200000 → stored since_at 16:00, float 200000,
    // cash_in 30000, paid_out 3500, expected 226500, counted 222500, left 200000; the toast says "₹40 short."
});

it('starts from nothing before the first count', function () { /* no counts, one ₹500 cash bill: since null, float 0, expected 50000 */ });

it('keeps a cancelled bill\'s cash in the drawer', function () { /* paidBill cash ₹500, cancelled by the owner: expected still includes 50000 */ });

it('undoes a paid-out only by the same login within 10 minutes', function () {
    // same login at +9 min → deleted; other login → CounterException; same login at +11 min → CounterException
});

it('needs a note saying what the cash was for', function () { /* Livewire counter payOut with empty note → validation error */ });

it('shows the cash sheet with Pay out cash and Count the cash', function () {
    Livewire::actingAs($staff)->test(Counter::class)->call('openCash')
        ->assertSee('Cash in the drawer')->assertSee('Pay out cash')->assertSee('Count the cash');
});
```

`tests/Feature/Hub/CashOnPcTest.php`:

```php
it('pays out and counts while offline, and sends both up with their figures intact', function () {
    // pairedPc(DeadTransport); onHub: paidBill cash ₹300; PayOutCash ₹35; CountCash counted ₹260
    // switch to InProcessTransport; syncPc(); a later paid bill on the PC; syncPc() again
    // onCloud: CashCount expected 26500, counted 26000, cash_in 30000, paid_out 3500 — unchanged
});
```

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement** (sheet as sketched in spec 8.1;
  amounts entered in rupees; after saving a count the toast says "Counted ₹2,225. ₹40 short." /
  "₹40 over." / "Matches."). Works on the website counter for clubs without a PC through the same
  `attempt()` wrapper.
- [ ] **Step 4: Run the suite** and `npm run build`, expect all pass.
- [ ] **Step 5: Commit** — "Counter: pay out cash and count the cash"

---

### Task 11: Counter: the owner cancels a paid bill

**Files:**
- Create: migration `2026_12_17_000006_add_cancelled_to_bills.php` (`cancelled_at`,
  `cancelled_by`, `cancel_reason`), `app/Counter/CancelPaidBill.php`
- Modify: `app/Models/Bill.php` (`CANCELLED = 'cancelled'`), `app/Livewire/Counter.php`
  (`cancelPaidBill()`, `$cancelBillReason`; open-bills sheet data adds `paid_today` for the owner),
  `resources/views/livewire/counter/open-bills.blade.php` ("Paid today" list, owner only),
  `resources/views/livewire/counter/bill-sheet.blade.php` (`Cancel bill` with reason, owner only),
  `app/Http/Controllers/InvoiceController.php` and the invoice view (cancelled bills shown with a
  `Cancelled` stamp), `app/Hub/ApplyPush.php` (USERS `cancelled_by` already listed)
- Test: `tests/Feature/Counter/CancelPaidBillTest.php`

**Interfaces:**
- Produces: `CancelPaidBill::handle(Bill $bill, string $reason, User $by): Bill` — owner only
  (`CounterException('Only the owner can cancel a paid bill.')`), paid bills only, reason required
  (3–120 chars); keeps `invoice_number`; logs `bill.cancelled` with the reason. The counter's
  toast after cancelling: "Bill cancelled. If you gave money back, record it with Pay out cash."
  The open-bills badge and `CounterBoard` keep counting open bills only.

- [ ] **Step 1: Write the failing tests**

```php
it('lets the owner cancel a paid bill, which keeps its number', function () {
    $bill = paidBill(); $owner = owner();
    Livewire::actingAs($owner)->test(Counter::class)->call('openBill', $bill->id)
        ->assertSee('Cancel bill')->set('cancelBillReason', 'Charged the wrong table')->call('cancelPaidBill');
    expect($bill->fresh())->status->toBe('cancelled')->invoice_number->toBe('SP1/2627/000001')->cancelled_by->toBe($owner->id);
});

it('hides Cancel bill from staff and refuses them', function () { /* assertDontSee; CancelPaidBill → CounterException */ });

it('lists today\'s paid bills for the owner only', function () { /* owner sees "Paid today" with the invoice number; staff doesn't */ });

it('shows a cancelled invoice as cancelled', function () { /* GET /i/{token} → 200, see 'Cancelled' */ });

it('cancels on the PC offline and sends it up', function () { /* pairedPc; onHub CancelPaidBill; syncPc; onCloud status cancelled */ });
```

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement.** - [ ] **Step 4: Run the suite**
  and `npm run build`, expect all pass. - [ ] **Step 5: Commit** — "Counter: the owner cancels a paid bill"

---

### Task 12: Takings and GST reports

**Files:**
- Create: `app/Reports/DayRange.php`, `app/Reports/TakingsReport.php`, `app/Reports/GstReport.php`,
  `app/Reports/PcFreshness.php`
- Create: `app/Filament/Pages/Takings.php`, `app/Filament/Pages/GstReport.php` (+ views; CSV
  download actions), a render hook that shows `PcFreshness` on money pages
- Test: `tests/Feature/Reports/TakingsReportTest.php`, `tests/Feature/Reports/GstReportTest.php`,
  `tests/Feature/Admin/ReportPagesTest.php`

**Interfaces:**
- Produces:
  - `DayRange::of(Club $club, CarbonInterface $from, CarbonInterface $to): DayRange` with
    `start`, `end` (the first day's opening and the last day's closing or midnight + closing
    time for closed days) and `dayOf(CarbonInterface $at): string` (Y-m-d business day).
  - `TakingsReport::for(Club $club, DayRange $range): array{days: list<array>, totals: array}` —
    per day and in total: `tables_paise` by `snooker|pool|ps5_single|ps5_double`, `cafe_paise`,
    `discount_paise`, `discount_count`, `takings_paise`, `gst_paise`, `methods` (`cash|upi|card`
    paise), `sessions` (`walk_in|online|phone` counts), `no_shows`, `cancelled_count`,
    `cancelled_paise`, `expenses_paise`, `net_paise` (takings − expenses),
    `net_after_gst_paise` (takings − GST − expenses), `discount_reasons` (list), `bills_count`.
  - `GstReport::for(Club $club, DayRange $range): array{invoices: int, first: ?string, last: ?string, cancelled: list<string>, by_rate: list<array{rate_bp:int, taxable_paise:int, cgst_paise:int, sgst_paise:int, total_paise:int}>, by_code: list<array{hsn_sac:string, taxable_paise:int, cgst_paise:int, sgst_paise:int, total_paise:int}>, b2b: list<array{invoice_number:string, buyer_gstin:string, buyer_name:string, taxable_paise:int, tax_paise:int, total_paise:int}>}`
  - `PcFreshness::notice(Club $club, CarbonInterface $now): ?string` — the exact copy when the
    club has a PC whose `caught_up_at` is null or older than 60 s; null otherwise.
  - CSV columns: one row per day with the totals' keys in rupees (Takings); one row per rate, then
    per code, then B2B invoices (GST).

- [ ] **Step 1: Write the failing tests** (clock Thu 10 Dec 2026; club open 11:00–01:00)

```php
it('adds up a day: tables by game, café, discounts and payment methods', function () {
    paidBill(station('Snooker 1'), 72, ['cash' => 50000]); // ₹432 + ₹120 sandwich − ₹52 = ₹500
    paidBill(station('Pool 1'), 60, ['cash' => 30000, 'upi' => 20000]); // split
    $r = TakingsReport::for(Club::current(), DayRange::of(Club::current(), ist('2026-12-10'), ist('2026-12-10')));
    expect($r['totals'])->takings_paise->toBe(/* sum of the two bills' total_paise */)
        ->methods->toBe(['cash' => 80000, 'upi' => 20000, 'card' => 0]);
});

it('counts a bill paid at 12:30 AM in the night it belongs to', function () {
    // a bill paid at ist('2026-12-11 00:30') is in the 10 Dec day, not 11 Dec
});

it('leaves cancelled bills out of takings and counts them separately', function () {
    // two paid bills, one cancelled: takings_paise = the other's total_paise; cancelled_count 1,
    // cancelled_paise = the cancelled bill's total_paise; bills_count 1; its cash not in methods
});

it('counts sessions by how they started, and no-shows', function () { /* walk-in, checked-in online, checked-in phone, one no_show */ });

it('subtracts panel and counter expenses', function () { /* net_paise and net_after_gst_paise */ });

it('builds the GST report from the stored line figures', function () {
    // one bill with time (18%) and café (5%) lines; by_rate totals equal the sums of the stored
    // bill_lines figures; first/last invoice numbers; a B2B invoice listed; a cancelled one listed
});

it('warns that takings may be behind when the PC hasn\'t caught up', function () {
    giveClubAPc(['caught_up_at' => ist('2026-12-10 19:42:10')]); Carbon::setTestNow(ist('2026-12-10 19:45'));
    expect(PcFreshness::notice(Club::current(), now()))
        ->toBe("The club PC last sent its records at 7:42 PM. Takings after that will appear when it's back online.");
});

it('downloads the takings as CSV', function () {
    owner(); paidBill();
    Livewire::test(TakingsPage::class)->callAction('csv')->assertFileDownloaded('takings-2026-12-01-to-2026-12-10.csv');
});
```

Write the sketched tests in full before implementing; every expected number is derived from the
bills the test builds (read their `total_paise` and stored line figures), never typed from memory.

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement** with grouped queries (one per
  figure family) over the range, then bucketing rows by `DayRange::dayOf()` in PHP. Add indexes
  `bills(club_id, status, paid_at)` and `expenses(club_id, spent_on)` in a migration if missing. Pages: a date
  range form (presets Today, Yesterday, This month, Last month), figure cards, a per-day table,
  CSV action. Takings default: this month; GST default: last calendar month.
- [ ] **Step 4: Run the suite**, expect all pass. Also run the MariaDB suite for
  `tests/Feature/Reports`.
- [ ] **Step 5: Commit** — "Owner pages: takings and GST reports"

---

### Task 13: Bills, bookings and cash counts in the panel

**Files:**
- Create: `app/Filament/Resources/Bills/*` (list + view, read-only), `app/Filament/Resources/Bookings/*`
  (list + view + `cancel` action), `app/Filament/Resources/CashCounts/*` (list only)
- (No change to `CancelBooking`: with a `$by` login it already skips the customer-only checks,
  including the pause while the PC is offline.)
- Test: `tests/Feature/Admin/BillsBookingsCashTest.php`

**Interfaces:**
- Consumes: `CancelBooking` (existing), `TodayPause`, `PcFreshness` (Task 12).
- Consumes also: `CancelBooking::handle(Booking $booking, CarbonInterface $now, ?User $by, ?string $reason)`
  (existing; the panel passes the owner and a required reason).

- [ ] **Step 1: Write the failing tests**

```php
it('finds a bill by invoice number and opens it read-only', function () { /* search 'SP1/2627/000001'; view shows lines, tax summary, payments, who opened and closed it, and a link to /i/{token}; no edit action */ });

it('filters bills by status and payment method', function () { /* a cash bill, a UPI bill, a cancelled bill; filter upi → only the UPI bill */ });

it('shows a booking\'s history from the activity log', function () { /* booking made then cancelled: view lists both entries with times */ });

it('finds a booking by phone and cancels it with a reason', function () {
    owner(); $b = bookingAt(station('Snooker 2'), '2026-12-11 18:00', phone: '+919811112222');
    Livewire::test(ListBookings::class)->searchTable('98111 12222')->assertCanSeeTableRecords([$b])
        ->callAction(TestAction::make('cancel')->table($b), ['reason' => 'Customer called']);
    expect($b->fresh()->status)->toBe('cancelled');
});

it('lets the owner cancel today\'s booking while the PC is offline, and a check-in on the PC still wins', function () {
    // giveClubAPc(null, ['caught_up_at' => null]) → TodayPause active; the panel's cancel succeeds;
    // a PC row for the same booking arriving with checked_in → the merge keeps checked_in
});

it('lists cash counts with their difference, read only', function () { /* a count 40 short shows "₹40 short", the cash left and handed over; no edit action */ });

it('shows the PC freshness banner on money pages', function () { /* GET /admin/bills shows the copy */ });
```

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement.** - [ ] **Step 4: Run the suite**,
  expect all pass. - [ ] **Step 5: Commit** — "Owner pages: bills, bookings and cash counts"

---

### Task 14: Home

**Files:**
- Create: `app/Reports/TodaySummary.php`, `app/Filament/Pages/Home.php` (replaces the default
  dashboard; group `Today`; + view, 30-second poll)
- Test: `tests/Feature/Admin/HomeTest.php`

**Interfaces:**
- Consumes: `TakingsReport` (one-day range for today's business date), `CounterBoard::for()`
  (the floor), `CashDrawer` and the latest `CashCount`, `PcFreshness`.
- Produces: `TodaySummary::for(Club $club, CarbonInterface $now): array{takings: array, floor: list<array>, next_bookings: list<array>, expenses_paise: int, last_count: ?array, open_bills: array{count:int, total_paise:int}, pc: ?array{online: bool, last_sent: ?string}}`

- [ ] **Step 1: Write the failing tests**

```php
it('shows today\'s takings, the floor and the next bookings', function () {
    owner(); paidBill(); walkInAt(station('Pool 2'), '2026-12-10 19:00');
    $b = bookingAt(station('PS5 1'), '2026-12-10 20:30', phone: '+919811112222');
    $this->get('/admin')->assertSee('Takings')->assertSee('Pool 2')->assertSee('playing')->assertSee('8:30 PM');
});

it('counts a 12:30 AM bill in tonight\'s takings', function () { /* clock 00:45 on 11 Dec; bill paid 00:30 → in today's (10 Dec) total */ });

it('shows open bills, today\'s expenses and the last cash count', function () {
    // an open café bill ₹120; a ₹850 panel expense today; a count at 16:00 ₹40 short →
    // page shows "1 open bill · ₹120", "Expenses today ₹850", "Last cash count 4:00 PM: ₹40 short"
});

it('says when the club PC last sent its records', function () { /* clock 19:42:16; giveClubAPc(null, ['last_seen_at' => 19:42:08, 'caught_up_at' => 19:42:08]) → "Club PC: online · last sent 7:42:08 PM" */ });
```

- [ ] **Step 2: Run, expect FAIL.** - [ ] **Step 3: Implement** (layout as spec section 6; cards
  stack on a phone). - [ ] **Step 4: Run the suite**, expect all pass.
- [ ] **Step 5: Commit** — "Owner pages: home"

---

### Task 15: Phone-size browser check, README and deploy notes

**Files:**
- Create: `tests/Browser/admin-flow.mjs`
- Modify: `README.md` ("What's built so far": the owner pages, cash and bill cancelling; "First
  setup on the live site": `php artisan filament:assets` and `php artisan storage:link`; remove
  "`/admin` is still a placeholder" and the "until the owner pages are built" notes that no longer hold)

**Interfaces:**
- Produces: `node tests/Browser/admin-flow.mjs <siteUrl>` at 390 × 844: signs in as the demo owner,
  opens Home, changes the Pool price to ₹200 and sees `₹200` on the homepage, opens Takings, then
  signs in as demo staff and gets the 403 text on `/admin`. Prints each step; exits non-zero on a
  failure or a console error.

- [ ] **Step 1: Write the script.**
- [ ] **Step 2: Run it** against `php artisan serve` on a fresh demo-seeded database (restore the
  Pool price afterwards is unnecessary: throwaway database).
  Expected: every step prints `ok`; exit 0.
- [ ] **Step 3: Update the README.** - [ ] **Step 4: Commit** — "Owner pages: browser check and README"
- [ ] **Step 5: Stop the server** by its process id.

---

## Closing checks (after Task 15)

- Run: `./vendor/bin/pest` — Expected: all pass, 1 skipped.
- Run: `DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_DATABASE=sixpocket_test DB_USERNAME=sixpocket DB_PASSWORD=local-test-only ./vendor/bin/pest` — Expected: all pass.
- Run: `gh api "repos/reportvgm09-coder/sixpocket/actions/runs?branch=claude/zealous-meitner-pmgw9y&per_page=1" --jq '.workflow_runs[0].conclusion'` — Expected: `success` (the Windows build still passes with Filament in the codebase).
