# Counter Screen (part 1: walk-ins, café and billing) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give staff a counter screen at `/counter` to run walk-in sessions on all 6 stations and add café items, then close each bill as a GST tax invoice with discounts, split payment and gap-free invoice numbers.

**Architecture:**
- The domain rules are plain PHP classes. Each is tested on its own:
  - `app/Billing/` holds the maths, which talks to no database.
  - `app/Counter/` holds one action class per staff action. Each runs in a transaction and locks the rows it changes.
- The screen is one Livewire 4 page component. It calls those actions and polls the board state every 5 seconds. A small Alpine snippet ticks the timers between polls.
- A paid bill has a view-only invoice page at `/i/{token}`, which also serves as the print layout.

**Tech stack:** Laravel 13, PHP 8.3, Livewire 4.4 (which bundles Alpine), Pest 4, Vite, hand-written CSS that reuses the tokens in `resources/css/app.css`.

**Spec:** `docs/superpowers/specs/2026-12-11-sixpocket-booking-design.md`, sections 7, 8, 8.1, 9 and 10.

**Not in this plan (part 2, built with the booking engine):**
- the "Booked" card state and today's bookings list
- check-in, no-shows, clash warnings, moving a booking, phone bookings
- the chime for new online bookings
- the online-booking billing minimum

**Also not in this plan:** the owner cancelling a paid bill. That comes with the owner pages.

## Global Constraints

**Money**
- All money is stored as whole paise in integer columns. No floats are ever stored.
- Prices include GST.
- Each time line is rounded to the nearest rupee.
- The bill total is rounded to the nearest rupee and shown as a round-off line.

**Time charges**
- Per minute = hourly rate ÷ 60. Session length is rounded to the nearest whole minute.
- The minimum is 30 minutes per session, from the setting `billing_minimum_minutes`.
- If a session is under the minimum, the shortfall is charged at the last part's rate.

**Rates**
- Snooker ₹360/h
- Pool ₹180/h
- PS5: ₹200/h for 1 player, ₹250/h for 2 players

**GST maths, per line**
- `taxable = round(net × 10000 / (10000 + rate_bp))`
- `tax = net − taxable`
- CGST gets the odd paisa: `cgst = intdiv(tax + 1, 2)`, `sgst = tax − cgst`.
- A bill-level discount is spread over the lines in proportion to their amounts before tax. Each share is rounded down, and the leftover paise go to the largest line.

**Invoices**
- Format: `{prefix}/{fy}/{6-digit sequence}`, for example `SP1/2627/000123`. At most 16 characters. Numbers restart each 1 April in IST.
- A number is given only at payment.
- A paid bill is locked.

**Counter rules**
- The common actions take at most 2 taps: Start, then Stop & bill.
- The screen polls every 5 s.
- Every action writes an activity log row with who did it and when.

**Other**
- Time zone: Asia/Kolkata.
- Staff and the owner can both use `/counter`. Only the owner role gets owner pages, which are not in this plan.
- The seeders leave GST rates and SAC codes empty for the client's accountant to fill in. Only `DemoSeeder` fills in placeholder values, and they are marked DEMO.

## Review Focus

These are the inputs most likely to cause trouble. Each test lives in the task named.

1. **Two devices press Start on the same free table at once.** Exactly one session starts. The other gets "Snooker 1 is already in use." Test in Task 5.
2. **Stop & bill, or Mark paid, double-tapped or pressed on two devices.** The second press is refused with a message. It never adds a second set of time lines, a second payment or a second invoice number. Tests in Tasks 5 and 6.
3. **A café item's price changes, or the item is switched off, while it sits on an open bill.** The line keeps its price. A switched-off item can't be added again. Test in Task 6.
4. **GST not set up** (no club GSTIN, or a tax category with no rate). Mark paid is refused with a message that names what's missing. Nothing is half-written. Test in Task 6.
5. **Sessions across midnight and bills paid on 31 March / 1 April around IST midnight.** Minutes are correct, and the financial year follows IST, not UTC. Tests in Tasks 2 and 4.

---

### Task 1: Club setup data: stations, rates, tax categories, menu, GST details

**Files:**
- Create migrations:
  - `database/migrations/2026_12_14_000002_add_gst_details_to_clubs.php`
  - `…_000003_create_tax_categories_table.php`
  - `…_000004_create_stations_and_rates_tables.php`
  - `…_000005_create_menu_tables.php`
- Create models: `app/Models/{TaxCategory,Station,Rate,MenuCategory,MenuItem}.php`
- Create enums: `app/Enums/{Game,PlayerMode}.php`
- Create seeders and factories:
  - `database/seeders/ClubSetupSeeder.php`
  - `database/factories/{StationFactory,TaxCategoryFactory,MenuItemFactory}.php`
- Modify: `database/seeders/DatabaseSeeder.php` (call `ClubSetupSeeder`), `database/seeders/DemoSeeder.php`, `app/Models/Club.php`
- Test: `tests/Feature/ClubSetupSeederTest.php`

**Interfaces:**
- Produces enums:
  - `Game: string { Snooker='snooker', Pool='pool', Ps5='ps5' }`, with `label(): string`
  - `PlayerMode: string { Single='single', Double='double' }`, with `label(): string`, giving "1 player" or "2 players"
- Produces `Station`:
  - columns: `club_id, game, number, name, active, map_x, map_y, map_w, map_h, rotation, label_side, sort`
  - casts: `game` to `Game`
  - `rateFor(?PlayerMode $mode): Rate`
- Produces `Rate`: `club_id, game, mode(nullable), paise_per_hour, tax_category_id`
- Produces `TaxCategory`: `club_id, name, rate_bp(nullable), hsn_sac(nullable)`
- Produces `MenuCategory` (`club_id, name, sort, tax_category_id`) and `MenuItem` (`club_id, menu_category_id, name, description, price_paise, veg, available, on_website, sort, tax_category_id(nullable)`), with `MenuItem::taxCategory(): TaxCategory`, which falls back to the category's.
- Produces `Club`:
  - new columns: `legal_name, gstin, address, state, state_code, invoice_prefix` (default `SP1`)
  - relations `stations()`, `menuItems()`, `taxCategories()`
  - `missingGstDetails(): array<string>`, which returns the labels of empty fields

- [ ] **Step 1: Write failing tests**
  - `it('sets up the six stations with their map places')`: run `ClubSetupSeeder`. Assert the names `Snooker 1, Snooker 2, Pool 1, Pool 2, PS5 1, PS5 2` and Snooker 1's `map_x/map_y/map_w/map_h = 85/158/220/120`.
  - `it('prices each game per hour')`: `rateFor` gives 36000 for snooker, 18000 for pool, 20000 for PS5 single and 25000 for PS5 double.
  - `it('leaves GST rates for the accountant')`: two tax categories, both with `rate_bp` null. `missingGstDetails()` is not empty.
  - `it('can run twice without duplicating anything')`.
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/ClubSetupSeederTest.php`. Expected: FAIL, the class is missing.
- [ ] **Step 3: Implement the migrations, models, enums and an idempotent `ClubSetupSeeder`.** Use the map seed table from spec 5.3. The stations' `label_side` values are `left, top, bottom, bottom, side, side`. `DemoSeeder` adds:
  - the GST details: `Six Pocket Demo Pvt Ltd`, GSTIN `27AAAAA0000A1Z5`, Maharashtra, `27`
  - the tax rates: 1800 for table time, 500 for café, with SAC `DEMO`
  - the menu: Masala chai 30, Cold coffee 90, Lime soda 50, Water 20, Cheese Maggi 80, Fries 100, Club sandwich 120
- [ ] **Step 4: Run all tests.** Expected: PASS.
- [ ] **Step 5: Install Livewire** (`composer require livewire/livewire:^4.4`) **and commit.**

### Task 2: Time charges (pure)

**Files:** Create `app/Billing/TimeCharge.php` and `app/Billing/Segment.php` (a readonly value object). Test: `tests/Unit/TimeChargeTest.php`.

**Interfaces:**
- `new Segment(int $ratePaisePerHour, CarbonInterface $start, CarbonInterface $end, string $label)`
- `TimeCharge::lines(list<Segment> $segments, int $minimumMinutes = 30): list<array{label: string, minutes: int, amount_paise: int}>`
  - Each segment's minutes are `round(cumulative end) − round(cumulative start)`, counted in minutes from the session start. They therefore add up to the rounded total.
  - The shortfall below the minimum is added to the last segment.

- [ ] **Step 1: Write failing tests, with hand-worked literals:**
  - snooker 1 h 12 min → `[minutes 72, amount 43200]`
  - pool for 20 min → minimum, so `[30, 9000]`
  - PS5 for 50 min, single → `16700` (₹166.67, rounded to ₹167)
  - 29 min 30 s → 30 min, and 29 min 29 s → 29 min, which the minimum then takes to 30
  - PS5 single for 10 min, then double for 10 min → `[10, 3300]` and `[20, 8300]`, because the shortfall goes on the double part
  - a session from 23:40 to 00:52 IST → 72 minutes
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, and expect PASS. Commit.**

### Task 3: Bill totals with GST (pure)

**Files:** Create `app/Billing/BillMath.php` and `app/Billing/Discount.php`. Test: `tests/Unit/BillMathTest.php`.

**Interfaces:**
- `Discount::amount(int $paise)`, `Discount::percent(int $wholePercent)` and `->paiseOf(int $subtotal): int`. The result is capped at the subtotal; a percentage is rounded to the paisa.
- `BillMath::totals(list<array{amount_paise: int, rate_bp: int}> $lines, ?Discount $discount): array{lines: list<array{discount_share_paise, net_paise, taxable_paise, cgst_paise, sgst_paise}>, subtotal_paise, discount_paise, round_off_paise, total_paise, tax_by_rate: array<int, array{taxable_paise, cgst_paise, sgst_paise}>}`

- [ ] **Step 1: Write failing tests, with the literals worked by hand:**
  - **₹432 at 18%:**
    - taxable 36610, cgst 3295, sgst 3295
  - **₹120 at 5%:**
    - taxable 11429, cgst 286, sgst 285
  - **Both lines with ₹52 off:**
    - shares 4070 and 1130
    - nets 39130 and 10870
    - total 50000, round-off 0
    - line 1: taxable 33161, cgst 2985, sgst 2984
    - line 2: taxable 10352, cgst 259, sgst 259
  - **10% off a single ₹167 line:**
    - discount 1670
    - total 15000, round-off −30
  - **Discount bigger than the bill:** capped, total 0.
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, and expect PASS. Commit.**

### Task 4: Invoice numbers

**Files:**
- Create the migration `…_000006_create_bills_tables.php`, with these tables:
  - `bills`
  - `bill_lines`
  - `payments`
  - `invoice_counters`
  - `play_sessions`
  - `session_segments`
  - `station_blocks`
  - `activity_log`
- Create `app/Billing/InvoiceNumbers.php` and `app/Models/{Bill,BillLine,Payment,PlaySession,SessionSegment,StationBlock,Activity}.php`.
- Test: `tests/Feature/InvoiceNumbersTest.php`.

**Interfaces:**
- `InvoiceNumbers::financialYear(CarbonInterface $at): string`. It works in IST and returns, for example, `'2627'`.
- `InvoiceNumbers::next(Club $club, CarbonInterface $paidAt): array{number: string, financial_year: string}`. It must be called inside a transaction. It locks the `invoice_counters` row with `lockForUpdate()`.
- `Activity::record(string $action, Model $subject, ?User $by, array $data = []): void`
- Bill columns:
  - `club_id, access_token(unique)`
  - `customer_name, buyer_gstin, buyer_name`
  - `status(open|paid)`
  - `discount_type(amount|percent|null), discount_value, discount_reason`
  - `subtotal_paise, discount_paise, round_off_paise, total_paise`
  - `invoice_number(unique), financial_year`
  - `opened_by, closed_by, paid_at`

- [ ] **Step 1: Write failing tests:**
  - The first three numbers in FY 2026–27 are `SP1/2627/000001`, `…002` and `…003`.
  - 31 Mar 2027 at 23:59 IST gives `2627`. 1 Apr 2027 at 00:01 IST gives `2728`, and its numbering restarts at `000001`.
  - Each club counts separately.
  - Every number is at most 16 characters.
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, and expect PASS. Commit.**

### Task 5: Session actions

**Files:**
- Create in `app/Counter/`:
  - `CounterException.php`
  - `StartSession.php`
  - `StopSession.php`
  - `SwitchPlayers.php`
  - `MoveSession.php`
  - `SetExpectedEnd.php`
  - `BlockStation.php`
  - `UnblockStation.php`
- Create the `Station` helpers `openSession(): ?PlaySession`, `activeBlock(): ?StationBlock` and `isFree(): bool`.
- Test: `tests/Feature/Counter/SessionActionsTest.php`.

**Interfaces:**
- `StartSession::handle(Station $station, User $by, ?string $customerName = null, ?CarbonInterface $expectedEnd = null, ?PlayerMode $mode = null): PlaySession`
  - It opens a bill and a first segment, priced from `rateFor()`.
  - PS5 defaults to `Single`. Tables use `null`.
- `StopSession::handle(PlaySession $session, User $by): Bill`
  - It closes the segment and writes the time lines from `TimeCharge`.
  - A line's description looks like "Snooker 1 · 72 min" or "PS5 1 · 2 players · 20 min".
- `SwitchPlayers::handle(PlaySession, PlayerMode, User): void`
- `MoveSession::handle(PlaySession, Station $to, User): void`
- `SetExpectedEnd::handle(PlaySession, ?CarbonInterface, User): void`
- `BlockStation::handle(Station, User, string $reason, ?CarbonInterface $until): StationBlock`
- `UnblockStation::handle(Station, User): void`
- Every action throws `CounterException` with a message for staff.

- [ ] **Step 1: Write failing tests:**
  - A start, then a stop 72 minutes later, gives one line of 43200 and frees the station.
  - Starting a busy table fails with "Snooker 1 is already in use." **(review focus 1)** The test calls `StartSession` twice for the same station and checks that only one session exists. The row lock is real on MySQL. On SQLite the rule is enforced by the open-session check inside the transaction.
  - Stopping twice fails. The second stop adds no lines. **(review focus 2)**
  - Switching PS5 to 2 players after 10 minutes, then stopping 10 minutes later, gives lines of 3300 and 8300.
  - Switching players on a snooker table fails.
  - Moving to a busy or blocked station fails. Moving pool → snooker charges the snooker rate after the move.
  - A blocked station can't be started. Unblocking frees it. A block with a past `until` time no longer blocks.
  - Every action writes an `activity_log` row naming the user.
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement.** Each action:
  1. Wraps its work in `DB::transaction`.
  2. Takes `Station::lockForUpdate()` on the station or stations it touches.
  3. Checks the rules again after locking.
- [ ] **Step 4: Run, and expect PASS. Commit.**

### Task 6: Bill actions

**Files:**
- Create in `app/Counter/`:
  - `OpenCafeBill.php`
  - `AddMenuItem.php`
  - `RemoveOneItem.php`
  - `ApplyDiscount.php`
  - `PayBill.php`
- Create `app/Billing/BillSummary.php`, which feeds the bill's stored lines plus any running time into `BillMath` for display.
- Test: `tests/Feature/Counter/BillActionsTest.php`.

**Interfaces:**
- `OpenCafeBill::handle(Club, User, ?string $customerName): Bill`
- `AddMenuItem::handle(Bill, MenuItem, User, int $qty = 1): BillLine`
  - It merges into an existing line for the same item at the same unit price.
- `RemoveOneItem::handle(BillLine, User): void`
- `ApplyDiscount::handle(Bill, ?Discount, ?string $reason, User): void`
  - A reason of at least 3 characters is required when a discount is given.
  - Passing `null` clears the discount.
- `PayBill::handle(Bill, array<string,int> $payments, User, ?string $buyerGstin = null, ?string $buyerName = null): Bill`
  - `$payments` maps a method (`cash|upi|card`) to an amount in paise, with at most 2 methods.
  - The amounts must add up to the total.
  - It refuses while a session on the bill is still running.
- `BillSummary::for(Bill $bill, ?CarbonInterface $now = null): array`. It returns the same shape as `BillMath::totals`, plus `lines` with descriptions and `running` (bool).

- [ ] **Step 1: Write failing tests:**
  - Adding Cold coffee twice gives one line, quantity 2, ₹180.
  - After the menu price changes to ₹100, the existing line still says ₹90. Adding the item again creates a new line at ₹100. A switched-off item can't be added. **(review focus 3)**
  - A discount needs a reason.
  - Mark paid works like this:
    - It writes the per-line GST figures (the ₹52-off case from Task 3).
    - It records the payments.
    - It sets the invoice `SP1/2627/000001` and `paid_at`.
    - It writes the activity log.
  - A split payment of cash ₹300 + UPI ₹200 is accepted. Payments that don't add up to the total are refused with "Payments add up to ₹450, the bill is ₹500."
  - Paying twice fails, and there is still only one payment and one invoice number. **(review focus 2)**
  - Missing GSTIN, or a tax category with no rate, refuses payment with "Set the club's GST details first: GSTIN." or "Set a GST rate for Café food and drinks first." Nothing changes. **(review focus 4)**
  - A café-only bill can be opened, filled and paid.
  - Adding to, discounting, or removing from a paid bill fails.
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run, and expect PASS. Commit.**

### Task 7: Board state and the counter page

**Files:**
- Create:
  - `app/Counter/CounterBoard.php`
  - `app/Livewire/Counter.php`
  - `resources/views/livewire/counter.blade.php`
  - partials in `resources/views/livewire/counter/`: `card`, `start-sheet`, `manage-sheet`, `bill-sheet`, `block-sheet` and `open-bills`
  - `resources/views/components/layouts/staff.blade.php`
  - `resources/css/counter.css`
  - `resources/js/counter.js` (for the timers)
- Modify: `routes/web.php` (`/counter` → `Counter::class`), `vite.config.js`.
- Remove: `resources/views/counter/index.blade.php`.
- Tests: `tests/Feature/Counter/CounterBoardTest.php`, `tests/Feature/Counter/CounterPageTest.php`.

**Interfaces:**
- `CounterBoard::for(Club, CarbonInterface $now): array{stations: list<array{id, name, game, state: 'free'|'in_use'|'blocked'|'off', session?: array{id, customer, started_at, expected_end_at, mode, minutes, time_paise, cafe_paise, bill_id}, block?: array{reason, until}}>, open_bills: list<array{id, label, total_paise, running: bool}>}`
- The Livewire `Counter` actions are `start`, `stop`, `switchPlayers`, `move`, `setEnd`, `addItem`, `removeItem`, `discount`, `pay`, `openCafeBill`, `block` and `unblock`. Each calls the Task 5 and 6 actions and shows a `CounterException` message as a toast.

- [ ] **Step 1: Write failing tests:**
  - **The board:**
    - A free station shows `state 'free'`.
    - An in-use one shows its minutes and running time charge, with the minimum applied. Café items show separately.
    - A blocked one shows its reason.
  - **The page:**
    - Staff see all 6 station names.
    - Start, then stop & bill, leaves an open bill with a ₹432 line after 72 minutes.
    - Adding a café item and paying in cash shows the invoice number.
    - An error shows as a toast without breaking the page.
    - A guest is sent to `/login`.
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement the screen.**
  - **Cards:**
    - **Free** cards have a green dot and one **Start** button. The start sheet comes with defaults (open-ended, 1 player), so one more tap starts.
    - **In-use** cards glow pink and show:
      - a ticking `h:mm:ss` timer and "₹time + ₹café"
      - the customer name
      - "till 8:40 PM" or "open"
      - **Stop & bill** and **More**
    - **Blocked** cards are dimmed, show the reason and have **Unblock**.
  - **Top bar:** clock, **Café bill**, **Open bills (n)** and **Sign out**.
  - **Layout:**
    - 3 columns at ≥ 1000 px, 2 at ≥ 640 px, otherwise 1.
    - Touch targets are at least 48 px.
  - **Polling:** `wire:poll.5s` on the board.
- [ ] **Step 4: Run, and expect PASS.** Build with `npm run build`. **Commit.**

### Task 8: Invoice page, print and WhatsApp

**Files:**
- Create: `app/Http/Controllers/InvoiceController.php`, `resources/views/invoice.blade.php`, `resources/css/invoice.css`.
- Modify: `routes/web.php` (public `GET /i/{token}`).
- Test: `tests/Feature/InvoicePageTest.php`.

**Interfaces:**
- `GET /i/{token}` shows a paid bill's tax invoice. Anything else returns 404.
- `?print=1` adds `window.print()`.
- The page has a `wa.me` link with the text "The Six Pocket · Invoice {number} · ₹{total} · {url}".

- [ ] **Step 1: Write failing tests:**
  - **A paid bill** shows:
    - the legal name, GSTIN and invoice number
    - each line with its SAC
    - CGST and SGST for each rate
    - the round-off and total
  - **An open bill, or a wrong token,** returns 404.
  - **No sign-in** is needed.
  - **The page is marked `noindex`.**
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement.** The print CSS uses an 80 mm width and black on white.
- [ ] **Step 4: Run, and expect PASS. Commit.**

### Task 9: Check in a real browser, README, push

- [ ] Run `php artisan migrate:fresh --seed`, then `db:seed --class=DemoSeeder`. Drive the counter in Playwright at a tablet size (1180×820) and at a phone size (390×844):
  1. start Snooker 1
  2. add 2 Cold coffees
  3. travel the clock 72 minutes (use a debug-only `?now=` override? **No.** Create the session with a `started_at` in the past through tinker)
  4. stop & bill
  5. give 10% off with the reason "regular"
  6. split the payment cash + UPI
  7. open the invoice

  No console errors.
- [ ] Update the README's "What's built so far" and add the demo flow. Commit and push.
