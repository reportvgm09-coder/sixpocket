# Customers and credit Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Know customers by mobile number, let approved ones play on credit, and keep an exact account of what each owes.

**Architecture:** "credit" is a fourth way of paying a bill; each credit bill, repayment, write-off, cancellation and refund is one signed row in `credit_entries`, and a balance is their sum. Customers get a `uid` that travels between the website and the club PC, and every synced row that points at a customer carries the customer with it, because local ids differ.

**Tech Stack:** Laravel 13, Livewire 4, Filament 5, Pest 4, SQLite and MariaDB. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-24-customers-credit-design.md`

## Global Constraints

- Money is integer paise. Time zone Asia/Kolkata. Days are business days.
- Numbers are stored as `+91XXXXXXXXXX` (`IndianMobile::normalize`).
- Only customers the owner approved, up to their limit, get credit; only the owner's login overrides.
- Approvals and limits are set only in the owner pages.
- Every counter action works offline.
- The invoice never shows a customer's total balance.
- The GST report does not change.
- A repayment is never more than what is owed. Repayments are not takings.
- Undo of a counter repayment: same login, within 10 minutes, not already in a cash count (cash).
- TDD; `./vendor/bin/pint --quiet` before each commit; `npm run build` after CSS or JS.
- No model names in commits or files. Commit trailers as this session gives them.

## Review Focus

1. The same Take payment sent twice (double tap, retried request) records once. (Task 3)
2. The same number typed as `098…`, `+91 98…` or with spaces is one customer. (Task 1)
3. Two credit bills that together pass the limit: the second is refused. (Task 2)
4. A PC that still holds a removed customer's old name must not put it back on the website. (Task 4)
5. A cancelled credit bill that was already repaid shows that the club owes them, never a crash or a hidden amount. (Task 2)

---

### Task 1: Customers, accounts and balances

**Files:**
- Create: `database/migrations/2026_12_24_000001_create_credit_tables.php`, `app/Models/CreditAccount.php`, `app/Models/CreditEntry.php`, `app/Credit/Customers.php`, `app/Credit/Balance.php`
- Modify: `app/Models/Customer.php`, `app/Models/Bill.php`
- Test: `tests/Feature/Credit/CustomersTest.php`

**Interfaces:**
- Produces:
  - `customers.uid` (ulid, unique, filled for existing rows and by a `creating` hook); `bills.customer_id` (nullable FK); `cash_counts.repayments_paise` (default 0).
  - `credit_accounts`: id, club_id, customer_id, `active` bool, `limit_paise`, timestamps; unique(club_id, customer_id).
  - `credit_entries`: ulid id, club_id, customer_id, `type` (charge, repayment, writeoff, cancel, refund), `amount_paise` **signed** (charge and refund positive, the rest negative), `method` nullable, `bill_id` ulid nullable **without a foreign key** (the PC prunes bills), `note` nullable, `user_id` nullable, `source` (counter, panel), timestamps.
  - `CreditEntry::METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card']` and constants `CHARGE`, `REPAYMENT`, `WRITE_OFF`, `CANCEL`, `REFUND`, `COUNTER`, `PANEL`.
  - `Customers::forPhone(string $typed, ?string $name = null): Customer` (throws `CounterException('Enter a 10-digit mobile number.')`; a typed name replaces the stored one).
  - `Customer::displayName(): string` — the number when the name is the placeholder `Customer`.
  - `Balance::of(Club $club, Customer $customer): int`; `Balance::owing(Club $club): Collection` (customer_id => paise, non-zero only).
  - `Customers::visits(Club, Customer): int` (paid bills); `Customers::summary(Club, Customer): string`.

- [ ] **Step 1: Write the failing tests**
  - `it treats one number typed three ways as one customer` — `09876543210`, `+91 98765 43210`, `98765-43210` give one row, phone `+919876543210`, a `uid`.
  - `it refuses a number that isn't 10 digits` — the message above.
  - `it keeps the name already known when none is typed, and shows the number when there is none`.
  - `it sums a balance per club` — charge 50000, repayment -20000 gives 30000; another club's entry is ignored.
  - `it describes a customer in one line` — `New customer`; then `2 visits · owes ₹450 · 1 no-show`; negative balance reads `club owes ₹50`; on the hub the visits read `2 visits (90 days)`.
- [ ] **Step 2:** Run `./vendor/bin/pest tests/Feature/Credit` — FAIL (classes missing).
- [ ] **Step 3:** Implement the migration, models and two classes. `Customer`, `CreditEntry` use `RecordsSync` in Task 4, not here.
- [ ] **Step 4:** Run again — PASS; then the whole suite.
- [ ] **Step 5:** Commit "Customers and credit: accounts, balances".

### Task 2: Paying a bill on credit

**Files:**
- Create: `app/Credit/CreditRefused.php` (extends `CounterException`)
- Modify: `app/Models/Payment.php`, `app/Counter/PayBill.php`, `app/Counter/CancelPaidBill.php`
- Test: `tests/Feature/Credit/PayOnCreditTest.php`

**Interfaces:**
- Produces: `Payment::METHODS` gains `'credit' => 'On credit'`; `PayBill::handle(Bill $bill, array $payments, User $by, ?string $buyerGstin = null, ?string $buyerName = null, bool $override = false): Bill`.
- Refusals (`CreditRefused`): `Add the customer's mobile number to use credit.` · `{name} isn't approved for credit.` · `That's over {name}'s limit. {room} of {limit} left.` Override by a non-owner: `Only the owner can allow this.` Override never skips the number.

- [ ] **Step 1: Write the failing tests**
  - `it puts a bill on an approved customer's account` — ₹500 bill, `['credit' => 50000]`: paid, invoice numbered, one `charge` +50000 with the bill id, balance 50000.
  - `it splits a bill between cash and credit` — 20000 cash + 30000 credit → balance 30000.
  - `it refuses without a number, without approval, and over the limit` — each message; bill stays open; no entry; no invoice number used.
  - `it refuses the second bill that would pass the limit` — limit ₹600, two ₹500 bills.
  - `it lets the owner override, and logs it` (`credit.override`); `it doesn't let staff override`.
  - `it takes the credit back off when the bill is cancelled` — a `cancel` entry -50000; after a full repayment first, the balance is -50000.
- [ ] **Step 2:** Run — FAIL.
- [ ] **Step 3:** Inside `PayBill`'s transaction lock the customer's `credit_accounts` row (`lockForUpdate`) before reading the balance. `CancelPaidBill` adds the `cancel` entry for the bill's credit payment.
- [ ] **Step 4:** Run `tests/Feature/Credit` and `tests/Feature/Counter` — PASS; whole suite.
- [ ] **Step 5:** Commit "Customers and credit: pay a bill on credit".

### Task 3: Repayments, write-offs, refunds and the drawer

**Files:**
- Create: `app/Credit/TakeRepayment.php`, `app/Credit/UndoRepayment.php`, `app/Credit/WriteOff.php`, `app/Credit/Refund.php`
- Modify: `app/Counter/CashDrawer.php`, `app/Counter/CountCash.php`, `app/Models/CashCount.php`
- Test: `tests/Feature/Credit/RepaymentsTest.php`

**Interfaces:**
- `TakeRepayment::handle(Club $club, Customer $customer, int $paise, string $method, User $by, string $source = CreditEntry::COUNTER, ?string $token = null): CreditEntry` — `$token` (a ulid) becomes the entry's id; a repeat returns the first entry. Messages: `Enter the amount in rupees.` · `Pay by cash, UPI or card.` · `They owe {owed}. Take that much or less.` · `They don't owe anything.`
- `UndoRepayment::handle(CreditEntry $entry, User $by, CarbonInterface $now): void` — `Only a repayment you took in the last 10 minutes can be undone.` · `This repayment is already in a cash count.`
- `WriteOff::handle(Club, Customer, int $paise, string $reason, User $by): CreditEntry` — owner only; reason 3–120 (`Say why it's written off.`); at most what's owed.
- `Refund::handle(Club, Customer, int $paise, User $by): CreditEntry` — owner only; at most what the club owes.
- `CashDrawer::now()` returns also `repaid_paise` (cash repayments with source counter since the last count); `expected_paise = float + cash_in + repaid - paid_out`. `CountCash` stores `repayments_paise`.

- [ ] **Step 1: Write the failing tests**
  - `it lowers the balance and adds cash to the drawer` — ₹200 cash: balance -20000, drawer `repaid_paise` 20000; UPI leaves the drawer alone; a panel cash repayment does too.
  - `it records a repeated Take payment once`.
  - `it refuses more than is owed, nothing, and a wrong method`.
  - `it undoes a repayment within 10 minutes by the same login only` and `not once a cash count has it` (cash).
  - `it writes off and refunds, owner only, within the balance`.
  - `it keeps repayments in the cash count` — stored `repayments_paise`, expected includes it.
- [ ] **Step 2:** Run — FAIL. **Step 3:** Implement; every amount check runs in a transaction locking the account row. Each action writes an activity entry (`credit.repaid`, `credit.repayment_undone`, `credit.written_off`, `credit.refunded`).
- [ ] **Step 4:** Run `tests/Feature/Credit` and `tests/Feature/Counter/CashTest.php` — PASS; whole suite.
- [ ] **Step 5:** Commit "Customers and credit: repayments and the drawer".

### Task 4: Sync

**Files:**
- Create: `app/Sync/CustomerSync.php`
- Modify: `app/Sync/SyncTables.php`, `SyncRecorder.php`, `SyncRow.php`, `app/Hub/ApplyPush.php`, `HubSnapshot.php`, `FullRefresh.php`, `app/Console/Commands/HubPruneCommand.php`, `app/Models/{Customer,CreditAccount,CreditEntry}.php`
- Test: `tests/Feature/Hub/CreditSyncTest.php`

**Interfaces:**
- `SyncTables::UP` adds `customers`, `credit_entries`; `DOWN` adds `credit_accounts`; new `BOTH = ['customers', 'bookings', 'credit_entries']` (the website logs these as well as DOWN); `CUSTOMER_LINKED = ['bookings', 'bills', 'credit_accounts', 'credit_entries']`.
- A linked row travels without `customer_id`, with `customer => ['uid','phone','name','blocked_at','no_shows']|null`.
- `CustomerSync::resolve(?array $customer, ?int $localId, bool $fromHub): ?int` — match by uid, then phone, else insert. The website keeps its own uid, `blocked_at` and `no_shows`; the PC adopts the website's. A website record named `Removed` with no phone takes nothing from the PC.

- [ ] **Step 1: Write the failing tests** (with `pairedPc`, `syncPc`, `onHub`, `onCloud`)
  - `it sends a walk-in, their credit bill and a repayment up` — same balance on both sides.
  - `it brings approvals and owner repayments down` — then an offline PC enforces the limit on what it knows.
  - `it merges one number added on both sides, keeping the website's record`.
  - `it doesn't restore a removed customer from a stale PC copy`.
  - `it sends an undone repayment as a deletion` and `refuses a PC change to an owner-pages entry` (`The PC can only send entries made at the counter.`).
  - `it gives a newly paired PC every customer, account and entry`.
  - `it never prunes customers or account entries on the PC` — 100-day-old bill goes, customer and charge stay, balance unchanged.
- [ ] **Step 2:** Run — FAIL.
- [ ] **Step 3:** Implement. Customers in `ApplyPush` skip the by-id stored-row check (PC ids are unrelated); if the website's uid differs from the sent one, call `SyncRecorder::changed('customers', …)`. `DELETABLE` adds `credit_entries` (source counter only). The snapshot adds `customers` (all) and `credit_entries` (the club's); the refresh applies them and deletes none. Remove the customer delete from `HubPruneCommand`.
- [ ] **Step 4:** Run `tests/Feature/Hub` — PASS; whole suite; MariaDB run of `tests/Feature/Hub`.
- [ ] **Step 5:** Commit "Customers and credit: sync with the club PC".

### Task 5: Privacy

**Files:**
- Modify: `app/Console/Commands/PruneCustomersCommand.php`, `resources/views/site/privacy.blade.php`
- Create: `app/Credit/RemoveCustomerDetails.php`
- Test: `tests/Feature/Credit/PrivacyTest.php`

**Interfaces:**
- `RemoveCustomerDetails::handle(Customer $customer, ?User $by): void` — refuses when any club's balance is not zero (`Settle what's owed before deleting their details.`); name `Removed`, phone and blocked_at cleared, accounts `active = false`, `limit_paise = 0`, entries kept.

- [ ] **Step 1: Write the failing tests** — the nightly job keeps someone owing money or owed money, keeps someone with a paid bill in the last 12 months, removes an idle one; the privacy page says numbers taken at the counter and money owed are recorded, and that details are kept while money is owed.
- [ ] **Steps 2–4:** FAIL, implement (the command calls the action), PASS; whole suite.
- [ ] **Step 5:** Commit "Customers and credit: privacy".

### Task 6: Counter — numbers on walk-ins and bills

**Files:**
- Create: `app/Counter/SetBillCustomer.php`
- Modify: `app/Counter/StartSession.php`, `CheckInBooking.php`, `app/Livewire/Counter.php`, `resources/views/livewire/counter/{start-sheet,bill-sheet}.blade.php`, `resources/css/counter.css`
- Test: `tests/Feature/Counter/WalkInNumberTest.php`

**Interfaces:**
- `StartSession::handle(..., bool $allowClash = false, ?string $customerPhone = null)`; `begin(..., ?string $bookingId = null, ?Customer $customer = null)`; check-in passes the booking's customer.
- `SetBillCustomer::handle(Bill $bill, string $phone, ?string $name, User $by): Bill` — open bills only (`This bill is closed.`); a blank phone removes the customer.
- Livewire: `$customerPhone` on the start and bill sheets; `saveCustomer()`.

- [ ] **Step 1: Write the failing tests** — a walk-in with a number gets the customer on the bill and the known name; the sheet shows `Customers::summary`; a bad number starts nothing; a checked-in booking's bill has its customer; a café bill takes a number; a paid bill doesn't.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite; `npm run build`.
- [ ] **Step 5:** Commit "Counter: mobile numbers on walk-ins and bills".

### Task 7: Counter — credit at payment, and the invoice

**Files:**
- Modify: `app/Livewire/Counter.php`, `bill-sheet.blade.php`, `resources/views/invoice.blade.php`
- Test: `tests/Feature/Counter/CreditPaymentTest.php`

**Interfaces:**
- `$split` gains `'credit'`; `#[Locked] ?array $creditRefusal`; `payAnyway()` (owner) repeats the refused payment with `$override = true`.

- [ ] **Step 1: Write the failing tests** — `On credit` pays an approved customer's bill; over the limit shows the message; the owner sees `Allow anyway?` and it works; staff don't see it and `payAnyway()` refuses; a split with credit; the invoice lists `On credit` with the amount and no balance.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite; `npm run build`.
- [ ] **Step 5:** Commit "Counter: take payment on credit".

### Task 8: Counter — customers and Take payment

**Files:**
- Create: `resources/views/livewire/counter/{customers-sheet,customer-sheet}.blade.php`
- Modify: `app/Livewire/Counter.php`, `counter.blade.php`, `cash-sheet.blade.php`, `counter.css`
- Test: `tests/Feature/Counter/CustomersSheetTest.php`

**Interfaces:**
- `openCustomers()`, `openCustomer(int $id)`, `$customerSearch`, `$repayRupees`, `#[Locked] $repayToken` (new ulid each time the form is shown or used), `takePayment(string $method)`, `undoRepayment(string $id)`.
- List: with no search, those who owe, largest first, then recent, at most 30. The customer sheet shows visits, last visit, spend, no-shows, limit, balance, last 10 entries.
- The cash sheet shows `Credit repaid in cash` when above zero.

- [ ] **Step 1: Write the failing tests** — search by name and by part of a number; take ₹200 cash and see the balance and the drawer line; a repeated `takePayment` with the same token records once; undo appears only for your own recent one; a customer of another club's balance isn't shown.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite; `npm run build`.
- [ ] **Step 5:** Commit "Counter: customers and repayments".

### Task 9: Owner pages — customers

**Files:**
- Create: `app/Filament/Resources/Customers/{CustomerResource.php,Pages/ListCustomers.php,Pages/ViewCustomer.php}`, `resources/views/filament/customers/view.blade.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (money pages)
- Test: `tests/Feature/Admin/CustomersPageTest.php`

**Interfaces:**
- Slug `customers`, group `People and devices`; owner only; no create or delete action of Filament's.
- Columns: name, number, visits, last visit, owes, limit. Filters: `Owes money`, `Approved for credit`.
- View header actions: `Credit limit` (switch and ₹), `Record repayment`, `Write off`, `Record refund`, `Delete details`; each calls the Task 3 and 5 classes and shows their message on refusal.

- [ ] **Step 1: Write the failing tests** — list and filters; allow credit with ₹2,000 reaches the account and is logged; panel repayment has source `panel` and leaves the drawer alone; write-off needs a reason; delete is refused while owing; staff get 403 and can't call the actions.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite.
- [ ] **Step 5:** Commit "Owner pages: customers and their accounts".

### Task 10: Owner pages — Home and Takings

**Files:**
- Modify: `app/Reports/TakingsReport.php`, `TodaySummary.php`, `resources/views/filament/{home,reports/takings}.blade.php`
- Test: `tests/Feature/Reports/CreditFiguresTest.php`

**Interfaces:**
- Takings days and totals gain `methods.credit`, `collected` (cash, upi, card), `written_off_paise`. CSV columns after `Card`: `On credit`, `Credit collected (cash)`, `Credit collected (UPI)`, `Credit collected (card)`, `Written off`.
- `TodaySummary` gains `owed_paise`, `owed_count` (positive balances).

- [ ] **Step 1: Write the failing tests** — a credit bill counts in takings and under credit; a repayment next day appears under collected on that day and not in takings; write-off shown; Home reads `Owed to the club ₹450 · 1 person`; a 12:30 AM repayment counts the night before.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite.
- [ ] **Step 5:** Commit "Owner pages: credit in Home and Takings".

### Task 11: Browser check and README

**Files:**
- Create: `tests/Browser/credit-flow.mjs`
- Modify: `README.md`, `database/seeders/DemoSeeder.php` (one approved demo customer, `98000 00001`, limit ₹2,000)

- [ ] **Step 1:** Script at 390×844: owner sees the customer; staff start a walk-in with the number, stop, pay on credit, open the customer, take part payment in cash, see the drawer line; no console errors.
- [ ] **Step 2:** Run it against a throwaway demo database — every step `ok`, exit 0; look at the screenshots.
- [ ] **Step 3:** README: customers and credit on the counter and owner pages; `php artisan migrate` when updating.
- [ ] **Step 4:** Commit "Customers and credit: browser check and README".

## Closing checks (after Task 11)

- Run: `./vendor/bin/pest` — all pass, 1 skipped.
- Run: `DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_DATABASE=sixpocket_test DB_USERNAME=sixpocket DB_PASSWORD=local-test-only ./vendor/bin/pest` — all pass.
- Run: `gh api "repos/reportvgm09-coder/sixpocket/actions/runs?branch=claude/zealous-meitner-pmgw9y&per_page=1" --jq '.workflow_runs[0].conclusion'` — `success`.
