# The Six Pocket: admin panel (step 3)

Status: draft for the owner's approval.
Builds on:
- the main design, `docs/superpowers/specs/2026-12-11-sixpocket-booking-design.md`, section 9 (owner pages), 8.1 (GST) and 5.5 (booking rules)
- the local hub design, `docs/superpowers/specs/2026-12-16-local-hub-design.md`, section 8 (who owns what)

Marks: **[decided]** means the developer or the client chose it in conversation. **[my call]** means
the designer chose it and the developer can overrule it.

## 1. What this is and why

The owner runs the club from wherever they are. Today every setting lives in code or needs the
developer: prices, the café menu, opening hours, GST details, staff logins, pairing the club PC.
The money can only be seen by opening the database.

Step 3 gives the owner their own pages at `/admin` on the website, for their phone first:
- see today's takings and which tables are in use, from anywhere
- change prices, the menu, hours, tables, booking rules and staff logins without the developer
- get takings and GST reports for any dates, and a download for the accountant
- record expenses and see takings minus expenses
- know that the cash in the drawer matches what the counter took

**Expenses [decided: option B].** The owner records expenses in the admin panel. Staff also
record money they pay out of the cash drawer at the counter, which works without internet. When
staff count the cash, the counter works out what should be there, and the owner sees expected
against counted.

## 2. Goals, non-goals, anti-goals

### Goals
- Everything in the main design's section 9, adjusted for the club PC (section 4 below), plus
  expenses, the cash count and the owner's live view of the floor.
- Usable on a phone: every list and form works at 390 px wide.
- Every change the owner makes reaches the club PC within seconds, through the sync from step 2.
- The GST details and rates can be filled in by the owner, which unlocks payments at the counter.

### Non-goals (this step)
- Customer history, credit and the money customers owe (step 4).
- Printers and kitchen slips (step 5), lights (step 6), online payment and WhatsApp (step 7).
- Drag-and-drop map editing (positions are numbers with a live preview; main design, section 9).
- More roles (manager, café staff) and more than one club in the panel. The data already allows both.
- Stock and purchases for the café.

### Anti-goals: failure even if it "works"
- **The owner's numbers disagree with the invoices.** Every report is worked out from the stored
  bill lines and payments, the same figures the invoices print, never recomputed from rates.
- **A change in the panel breaks the counter.** Nothing the counter or old invoices point at can
  be deleted; it is switched off or hidden instead.
- **Staff can reach the panel,** or see money they shouldn't.
- **The owner is told today's takings are complete when the club PC hasn't sent them yet.**

## 3. Constraints

- **Stack:** Laravel 13, Livewire 4, PHP 8.3. MySQL on Hostinger, SQLite in tests.
- **Website only.** The panel runs in `cloud` mode. On the club PC, `/admin` is not found.
- **Who owns what (hub design, 8.1):**
  - Setup data (club, GST details, stations, rates, tax categories, menu, hours, staff) is
    written by the website and sent down to the PC. The panel is where it's written.
  - Play sessions, bills, bill lines, payments, blocks and the activity log are written by the PC
    and sent up. **The website never edits them.** The panel only reads them.
  - Bookings move both ways and settle by the booking merge rule.
- **Money** is whole paise. **Time zone** Asia/Kolkata. A night belongs to the business day it
  started in (a 12:30 AM bill on Friday night counts for Friday).
- **Hostinger:** no queue worker or long-running process on the website. Reports run on the page
  request, so they must stay fast for a year of one club's data.
- **Deploy (step 8) gains two steps:** publishing Filament's files (`php artisan filament:assets`)
  and linking the public storage folder for menu and receipt photos (`php artisan storage:link`).
- **The desktop installer** carries Filament's code too (same codebase), but its pages are off in
  `hub` mode.

## 4. Approaches

### 4.1 How the panel is built
- **Filament 5 [decided in the main design, section 9; version checked].** A Laravel admin
  toolkit: lists, filters, forms, uploads and dashboards out of the box, phone-friendly, and its
  assets load only on `/admin`. Filament 5 requires Livewire 4.4.9+ and supports Laravel 13, which
  this project already uses.
- **Hand-built Livewire pages** in the counter's style. They'd match the look exactly, but would
  take several times longer for about 15 pages of forms and lists, with no benefit to the owner.
- **A bought admin template.** It adds a second front-end stack and still needs every page
  written. Ruled out.

### 4.2 Expenses
- **A.** Only the owner records expenses, in the panel. Simple, but cash paid from the drawer is
  invisible, so the cash takings never match the drawer.
- **B [decided].** The owner records expenses in the panel, and staff record paid-outs from the
  drawer at the counter, offline too. A cash count at the counter compares expected and counted
  cash.

### 4.3 Cancelling a paid bill
The main design put "cancel a paid bill" on the owner pages. Bills belong to the club PC, so the
website must not change them.
- **On the counter, owner's login only [my call].** The owner opens the bill from the counter's
  open-bills or bill search, and cancels it with a reason. It works offline and syncs up like any
  bill change. For a club without a PC, the same counter screen on the website does it.
- Ruled out: a "cancel request" sent down from the website and applied by the PC. It's a new
  kind of sync message for an action the owner does rarely and usually at the club.

## 5. Access, sign-in and layout

- **Who:** the owner role only. Staff opening `/admin` get "You don't have access to the owner
  pages." (403). The panel checks the owner role on every request, so a role taken away works at
  once.
- **Sign-in:** the existing `/login`. Filament's own login page is switched off; `/admin` without
  a session sends the owner to `/login` and back.
- **Look [my call]:** Filament's dark theme with the site's pink accent and the club's logo. Not
  the counter's custom look.
- **Menu**, in four groups:
  - **Today:** Home
  - **Money:** Takings, GST report, Expenses, Cash counts, Bills, Bookings
  - **Club:** Tables, Prices, Opening hours, Booking rules, Café menu, Tax categories, Club & GST
    details
  - **People and devices:** Staff, Club PC, Activity log
- **The club PC's freshness, everywhere money shows:** when the club has a PC that hasn't caught
  up in the last minute, a banner says "The club PC last sent its records at 7:42 PM. Takings
  after that will appear when it's back online." Uses the hub's `caught_up_at`.

## 6. Home

```
 Today · Wed 16 Dec            Club PC: online · last sent 7:42:10 PM
 ┌──────────┬──────────┬──────────┬──────────┐
 │ Takings  │ Tables   │ Café     │ Bills    │
 │ ₹14,320  │ ₹11,240  │ ₹3,080   │ 23       │
 └──────────┴──────────┴──────────┴──────────┘
 Cash ₹6,100 · UPI ₹7,620 · Card ₹600
 Now: Snooker 1 playing 0:42 (₹252) · Pool 2 playing 1:10 · PS5 1 booked 8:30
 Next bookings: 8:30 PS5 1 Rahul · 9:00 Snooker 2 Amit …
 Expenses today ₹850 · Last cash count 4:00 PM: ₹40 short
```

- **Today's takings so far:** paid bills of the current business day, split into table time by
  game, café, discounts, and payment method.
- **The floor now:** each table's state (playing with time and running charge, booked soon,
  blocked, free), from the synced play sessions, blocks and bookings. Refreshes every 30 seconds.
- **Next bookings** for the rest of the day.
- **Expenses today** and the **last cash count** with its difference.
- **Open bills** (count and total) so the owner sees unpaid money at a glance.

## 7. Money pages

### 7.1 Takings
For one day or a date range (default: this month), by business day:
- table time by game (snooker, pool, PS5 single and double), café, total
- discounts given (amount, count, reasons listed)
- payment methods: cash, UPI, card (a split payment counts in both)
- sessions by how they started: walk-in, online booking, phone booking
- no-shows
- cancelled bills: count and amount (not counted in takings)
- expenses and **takings minus expenses**
- a table of one row per day, and **Download CSV**

Takings are the paid bills' totals including GST. A line under the totals shows the GST inside
them, so "takings minus GST minus expenses" is visible too [my call].

### 7.2 GST report
As the main design's 8.1: invoice count, first and last number, cancelled invoices; per GST rate
the taxable value, CGST, SGST and total; a summary per SAC or HSN code; invoices with a buyer
GSTIN listed separately; CSV download. Default range: last calendar month. All figures come from
the tax figures stored on each bill line when it was paid.

### 7.3 Expenses
- **List:** date, category, amount, how it was paid, who recorded it, where (panel or counter),
  note. Filters by date range, category and where. Totals at the top.
- **Add or edit (owner, in the panel):** date, category, amount, paid by (cash, UPI, bank
  transfer, card), note, and an optional photo of the bill or receipt.
- **Paid-outs recorded at the counter** show here too, read-only (they belong to the PC).
- **Categories:** the owner manages a short list. Seeded with Rent, Electricity, Salaries, Café
  supplies, Repairs, Cleaning, Other. A category in use can be hidden but not deleted.

### 7.4 Cash counts
One row per count: when, by whom, expected, counted, difference (short or over, coloured), cash
left in the drawer, cash handed over, note. Filter by date. The owner can't edit a count; it
belongs to the PC.

### 7.5 Bills
- Search by invoice number, customer name or date; filter by status (open, paid, cancelled) and
  payment method.
- Open a bill: its lines, tax summary, payments, who opened, closed or cancelled it, and a link to
  the customer invoice page. Read-only.

### 7.6 Bookings
- Search by code, phone or date; filter by status and source.
- Open a booking: details, customer, status history from the activity log.
- **Cancel** with a reason, for a booked (not checked-in) booking. On a club with a PC this is a
  website change that goes down, like a customer's own cancel; the booking merge rule keeps a
  check-in that happened first. It is allowed while the PC is offline (unlike a customer's cancel
  of today's booking): the owner is trusted to have checked, and the merge rule still protects a
  check-in made on the PC meanwhile.

## 8. Counter additions (club PC, and the website counter for a club without a PC)

### 8.1 Paid out
A **Cash** button in the counter's top bar opens a sheet:
```
 Cash in the drawer
 Since the 4:00 PM count:   float ₹2,000 + cash taken ₹5,400 − paid out ₹350
 Should be in the drawer:   ₹7,050
 Paid out:  4:35 PM  Café supplies  ₹200  Milk and bread   (Undo)
            6:10 PM  Cleaning       ₹150  Phenyl
 [ Pay out cash ]   [ Count the cash ]
```
- **Pay out cash:** amount, category (the owner's list), note (required, "what for"). Saved on
  the PC at once; works offline; goes up with the next sync.
- **Undo** removes a paid-out recorded in the last 10 minutes by the same login [my call];
  older ones stay, so the record can't be quietly changed later.

### 8.2 Count the cash
- Staff enter the **counted cash** and the **cash left in the drawer** for the next shift (the
  float). Handed over = counted − left. An optional note.
- **Expected** = the float left at the last count + cash payments since then − paid-outs since
  then. The first count ever has no float before it, so it starts from ₹0 [my call].
- Saved as a cash count on the PC (offline too) and shown to the owner (7.4). The difference is
  shown to staff as well when they save, so they can recount.
- Counts can happen at any time (shift change, closing); each starts a new "since" period.

### 8.3 Cancel a paid bill (owner only)
- In the counter's bill view, the owner's login sees **Cancel bill** on a paid bill, with a
  required reason. The bill becomes **cancelled**, keeps its invoice number, drops out of takings,
  and is listed as cancelled in the GST report. Its customer invoice page shows "Cancelled".
- Cash already taken for it is not changed automatically; if money was returned, the owner
  records a paid-out "Refund for SP1/2627/000123" [my call].
- Staff logins don't see the button.

## 9. Setup pages

Every change here is saved on the website and reaches the club PC with the next sync (seconds),
because these tables are already sent down.

### 9.1 Club & GST details
Name, address, phone, WhatsApp number, Google Maps link, hours text shown on the site; legal
name, GSTIN (format checked), state and state code, invoice prefix (up to 4 characters, changes
only take effect from the next financial year's numbering [my call: changing it mid-year would
break consecutive numbering]). A checklist at the top shows what the counter still needs before
it can take payment (GST details, a rate and code for each tax category) and turns green when done.

### 9.2 Tax categories
Name, GST rate (%), SAC or HSN code. Changes apply to bills paid after the change; paid bills keep
their stored figures.

### 9.3 Prices
One row per game and mode: snooker, pool, PS5 one player, PS5 two players: price per hour and its
tax category. A change applies to tables started after the change; tables already playing keep
the price they started with (stored on the session segment). The website's price cards update at
once.

### 9.4 Tables
- Name, game, number, active or switched off, and map position (x, y, width, height, rotation,
  label side) as numbers with a **live preview** of the floor map beside the form.
- Adding a table also needs its price to exist for that game.
- **Switching a table off** that has upcoming bookings shows them, and asks to confirm; the
  bookings stay and the counter flags them (staff move them). A table can't be deleted once it has
  ever been played or booked [my call]; it's switched off instead.

### 9.5 Opening hours and special days
- One row per weekday: opens, closes (after midnight allowed), or closed.
- Special days: a date, closed or different hours, and a note shown on the site ("Closed for
  Diwali").
- Changing hours doesn't cancel bookings outside the new hours; the page lists them so the owner
  can call those customers [my call].

### 9.6 Booking rules
The settings in the main design's 5.5, moved from the code into the database so the owner can
change them (and the PC gets them):
- how many days ahead customers can book (today plus N), how far ahead staff can book callers
- booking lengths offered, and the shortest
- how long a table is held after the start before it's a no-show
- online bookings one number can hold
- how long an open-ended walk-in holds a table
- the counter's minimum charge (now 30 minutes, currently a code setting)

The step between start times stays fixed at 30 minutes [my call: changing it would change every
booking slot and isn't something the owner asked for].

### 9.7 Café menu
Categories (name, order, tax category) and items: name, description, price, veg or non-veg,
optional photo, available today, show on website, order, and an optional tax category that
overrides the category's. Photos are resized to 800 px wide WebP on upload and kept on the
website only (the counter doesn't show them). An item on a bill can't be deleted; it's hidden.

### 9.8 Staff
- List: name, mobile, email, role, active, last sign-in.
- **Add:** name, mobile (or email), role (staff or owner), and a password the owner sets, shown
  once.
- **Switch off:** signed out on the next page, on the website and the PC (existing behaviour).
- **Reset password:** the owner sets a new one.
- **Sign out everywhere:** ends every session and every "keep me signed in" device for that
  login, including the club PC. This needs a new "signed out at" time on the login, which goes down
  to the PC like the rest of the login [my call]. A session that began before that time is ended.
  "Keep me signed in" tokens aren't synced (they stay on each device), so when the PC applies a
  newer "signed out at" it also clears that login's token on the PC; the website clears its own.
- The owner can't switch off or demote their own login, so the club always has an owner.

### 9.9 Club PC
- Status: paired or not, last contact, app version, changes waiting, last caught up.
- **Pair a PC:** shows the one-time code (valid 15 minutes) and the steps from the setup guide.
  Same rules as the command, including the warning when an old PC may still have changes; the
  owner confirms to go ahead.
- **Disconnect:** the website's own counter takes over. Same warning.
- Installer link: the latest release on GitHub.

### 9.10 Activity log
Read-only list: when, who, what, and the bill or booking it was about, with filters by date,
login and action.

## 10. Data

### 10.1 New tables
- **expense_categories** (int id): club, name, sort, hidden. Written by the website, sent down.
- **expenses** (ULID): club, category, spent_on (date), amount_paise, method (cash, upi, bank,
  card), note, photo_path, recorded_by (login), source (panel or counter), created_at.
  - Panel expenses: written and kept on the website only; never sent down.
  - Counter paid-outs: written on the PC (method cash), sent up; the website never edits them.
    Undo within 10 minutes is a delete, which the website accepts for this table.
- **cash_counts** (ULID): club, counted_at, counted_by, expected_paise, counted_paise,
  left_paise, note, and the period it covers (since, cash in, paid out) stored as figures so later
  changes can't alter it. Written on the PC (or the website counter for a club without one), sent
  up.

### 10.2 New columns
- **clubs:** the booking rules from 9.6 and the counter's minimum charge (sent down with the club).
- **bills:** cancelled_at, cancelled_by, cancel_reason; status gains **cancelled**.
- **users:** signed_out_at (sent down).

### 10.3 Ownership, added to the hub design's table
| Data | Written by | Moves |
|---|---|---|
| Expense categories, booking rules (on clubs), signed_out_at (on users) | website | down |
| Panel expenses | website | stays on the website |
| Counter paid-outs, cash counts | PC (website for a club without a PC) | up |
| Bill cancellation | PC (owner at the counter) | up |

## 11. Rules and edge cases

- **Business day** everywhere: a report for 16 Dec includes bills paid until closing on the
  night of the 16th (past midnight).
- **What counts as takings:** paid bills only, by the time they were paid. Open and cancelled
  bills are shown separately.
- **Reports never recompute tax:** they add up the stored line figures.
- **Deleting:** setup rows anything points at (tables, rates, tax categories, menu items and
  categories, expense categories, logins) can't be deleted, only switched off or hidden. The
  panel offers delete only for rows nothing points at.
- **Validation** with plain messages: prices above zero, GST rate 0–28%, GSTIN format, hours in
  half-hour steps, special day not in the past, mobile numbers in the site's format.
- **Every change in the panel is logged** in the activity log with who made it (new actions:
  price changed, hours changed, staff added, and so on).
- **The club PC offline:** setup changes wait on the website and reach the PC when it's back
  (existing sync). The Club PC page says how many changes are waiting.

## 12. Testing

- Pest feature tests for each page: the owner can, staff can't (403), validation messages, and
  that changes are recorded for the PC (change log) where they should be.
- Report figures tested against bills built by the existing billing code, including discounts,
  split payments, cancelled bills, a night past midnight and two GST rates.
- Counter: paid-out and cash count tests on the PC side (offline, sent up, undo window), and the
  owner-only cancel.
- Sync: the new tables and columns go the right way, and the website refuses a counter row for
  another club (existing ownership checks extended).
- A browser check of the panel at phone size: sign in as owner, change a price, see it on the
  homepage; and as staff, get 403.

## 13. Left to the builder

- The exact Filament resource and page structure, widgets and filters.
- Report queries and indexes (one club, about a year of data, must answer in well under a second).
- How the floor-now card reuses the counter's board code.
- CSV column layouts, as long as each matches the report on screen.

## 14. Questions for the client (none block building)

- The real GST rates and SAC/HSN codes (from the accountant); entered in the panel once built.
- Whether the expense categories suit them; editable in the panel.
