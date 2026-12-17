# Admin panel: decisions made while building

The calls made during the build of `docs/superpowers/plans/2026-12-17-admin-panel.md`, where the plan or the design left a choice open or turned out wrong. Each says what was decided, why, and what it costs if it's wrong.

## Decisions

### Before Task 1

- Task 10's test "keeps a cancelled bill's cash in the drawer" needs Task 11's bill cancelling, so it moves to Task 11 (written there, against Task 10's CashDrawer) — order of tasks — none.
- Task 1's test that staff can't call an owner page directly targets Filament's Dashboard, which Task 14 replaces with Home; Task 14 repoints that test at Home — keeps Review Focus 4 pinned — none.

### Task 1

- a Home page (extends Filament's Dashboard, OwnerOnly) is created now instead of using the stock Dashboard — the staff direct-call test needs an owner page; Task 14 fills it — none.
- the owner lands on /counter after signing in on the club PC (Role::homePath) — /admin is 404 there — none.
- AuthenticateOwner signs out switched-off logins itself (EnsureClubMember::signOut) — Laravel's middleware priority runs auth middleware ahead of club.member — none.
- composer -W also raised laravel/framework 13.46→13.48 and symfony 7.4.26→7.4.27 (patch releases; clears the Symfony advisories) — suite green — low.
- "lets the owner in" asserts the brand, not the menu groups — Filament only shows a group once it holds a page; later tasks see their groups — none.

### Task 2

- clubs.durations is a comma string ("60,90,120,180"), not JSON — a column default that works on MySQL, MariaDB and SQLite — none.
- added BookingRules::for(Club) beside current(), so charges and the counter read the session's own club — none.
- "customers see the new window" checks /api/availability for a date 4 days ahead (422 before, 200 after) instead of counting bookableDates(…, 5), which passes whatever the rule — stronger test — none.
- a shared SettingsPage base (one form + Save) is added for booking rules, club details and opening hours — none.

### Task 3

- no separate "hours text" on the club — the site's hours line is worked out from Opening hours (OpeningHours::summary), so a typed text could disagree with it — the owner can't word the hours freely; low.
- paidBill() takes ?array $payments (null = pay the whole total in cash) instead of a ['cash' => 50000] default, so other stations and lengths still pay exactly — none.
- the state code is checked against the GSTIN's first two digits — a real GSTIN always starts with it — none.
- OwnerResource base (owner check on every action, rows scoped to the current club, delete refused for rows in use) — none.

### Task 4

- the counter flags a booking on a switched-off table ("Table off" in the list; "… is switched off. Move this booking" in its sheet) — spec 9.4 says the counter flags them; the plan had no step for it — none.
- prices can't be created or deleted in the panel (one per game and mode, seeded) — every game needs its price — none.
- Filament's default avatars come from ui-avatars.com, sending the owner's name to a third party; replaced by InitialsAvatar (a local SVG), with a test — privacy — none.
- the rates list asserts delete doesn't exist (assertActionDoesNotExist) rather than hidden — there is no delete action — none.

### Task 5

- weekday tests use ->set('data.days.N.…') instead of fillForm(['days.N.…']) — fillForm replaces the whole days list with the one row given — none.
- a closed special day's note becomes the customer's closed-day message on the booking sheet ("Closed for a private event"), spec 9.5 "a note shown on the site" — none.
- special days in the past can't be edited or deleted — they decide which night old bills belong to — the owner can't tidy old entries; low.
- times are picked from half-hour lists, so "hours in half-hour steps" holds by construction — none.

### Task 6

- "hidden" = available off + on_website off (no new column) — the counter lists only available items and the site only on_website ones, so both already hide it; a "Hide" row action appears for sold items in place of Delete — cost if wrong: the owner can't tell a hidden item from one switched off by hand (both show both toggles off).
- photos also fill the homepage café rail's placeholder tiles — the slot was already there; same photo, no new upload — cost if wrong: none beyond a few KB per tile, lazy-loaded.
- replacing or removing a photo deletes the old file — keeps storage tidy on shared hosting — cost if wrong: an old photo is gone if the owner wanted it back (they re-upload).
- categories live under Café menu → Categories (not their own menu entry) — the spec lists one "Café menu" entry in the Club group — cost if wrong: one extra tap to reach categories.
- veg is a three-way select (Veg / Non-veg / Don't show) — the column is nullable and the site hides the mark when null — none.

### Task 7

- new logins and role changes are logged for the PC by hand (SyncRecorder::membership) — the role lives on the club_user row, written without a model, so they'd otherwise wait for the 10-minute full refresh — cost if wrong: none (two extra change-log rows).
- deleting an unused login is not pushed to the PC at once; the full refresh drops it — the PC may hold unsent rows by that login — cost if wrong: a deleted (never-used) login can still sign in on the PC for up to 10 minutes; switching it off acts at once.
- "Sign out everywhere" is offered for the owner's own login too, and ends this session — a lost phone is the main reason to use it — cost if wrong: the owner signs in again.
- resetting a password doesn't end other sessions; the dialog points to "Sign out everywhere" — keeps the two actions separate — cost if wrong: a reset after a leak leaves devices signed in until the owner also signs out everywhere.
- a session with no sign-in time (begun before this change) counts as begun at 0, so any sign-out-everywhere ends it — none.
- the sign-in time is noted by an auto-discovered listener on Login (also fires for "keep me signed in" sign-ins) — none.

### Task 8

- the replace warning now names what's being done ("Pairing now…", "Disconnecting now…") and, with nothing waiting but the PC seen in the last 10 minutes, says "was in touch in the last 10 minutes and may still be working" instead of "still has 0 changes" — the owner now reads it on the page; PairingTest updated — cost if wrong: the sixpocket:hub-pair command prints the new wording too.
- the hub's cursor is stored as max(stored, sent) at each sync — the cursor the PC sends is what it has applied; never moves back on a retried request — cost if wrong: after a PC restore from an old backup the waiting count reads low until it catches up.
- the warning test uses assertMountedActionModalSee — Filament 5 renders action modals outside the page HTML — none.
- Rate::label() moved onto the model (RateResource::label delegates) — the activity log needs it and a model shouldn't call a panel class — none.
- pairing and disconnecting are logged (hub.pairing_code, hub.disconnected) — "every panel change is logged" — none.

### Task 9

- SyncRecorder left unchanged — on the website it only records bookings and DOWN tables, and expenses is UP, so panel expenses are never recorded already (pinned by "keeps panel expenses on the website") — none.
- ApplyPush also refuses an upsert whose source isn't "counter" or that lands on a stored panel row, not only deletes — otherwise a PC could overwrite an owner's expense by id — none.
- the PC's cleanup of cash counts moves to Task 10, which creates that table — none.
- expense dates can't be in the future; hidden categories can't be picked for a new expense but stay on an existing one being edited — cost if wrong: the owner can't log a post-dated cheque ahead of time.
- the total "at the top" is the list page's subheading, following the filters — none.
- categories are reached from Expenses → Categories, not a menu entry of their own — matches the café menu — none.

### Task 10

- a paid-out can't be undone once a cash count has taken it in ("This paid-out is already in a cash count.") — undoing it then would leave the next period's expected figure short by that amount — cost if wrong: staff ask the owner to note the mistake instead.
- the drawer's periods use payment and paid-out created_at, strictly after the last count and up to now — a sale in the same second as a count falls in that count — cost if wrong: a rare one-second edge.
- the PC's cleanup keeps the latest cash count however old, and clears older counts past 90 days once sent — the drawer's next period starts from the latest — none.
- a missing note or amount is a toast error through attempt(), like the rest of the counter, not a Livewire validation error — matches the counter's pattern — none.
- the "since" line says "Since the 4:00 PM count" for a count in the last 12 hours, else "Since the count on 9 Dec, 11:30 PM", and "Since the first sale" before any count — none.
- paying out more than the expected cash isn't refused — the float before the first count is unknown — cost if wrong: a typo'd large paid-out shows as a big shortfall at the next count.

### Task 11

- the offline test builds its bill with the paired PC's staff login and a café item made on the website — paidBill() creates a staff login on the PC that the website never saw, so the push is refused (correctly) — none, test setup only.
- the cancel reason shows on the counter, never on the customer's invoice; the invoice shows a "Cancelled" stamp and date — the reason is internal — low.
- "Paid today" (owner only) lists bills paid on the current business day, so the owner can open one and cancel it; cancelled ones stay listed with a tag — the brief needs a way to reach a paid bill — low.
- bills.cancelled_by added to User::inUse — a login that cancelled a bill is kept — none.

### Task 12

- table time and café in Takings are the lines' prices before the bill's discount; discounts are shown next to them, and takings is bills.total_paise (after discount and round-off) — the brief lists all three without saying which side of the discount — low: the cards don't add up exactly to takings by the round-off.
- the GST report's invoice count, first and last numbers include cancelled invoices (they were issued), which are listed; cancelled bills' figures are left out of by_rate, by_code and B2B — matches how invoice series are reported — low.
- sessions are counted by when they started (business day of started_at), no-shows by the booking's start time; walk-in = a session no booking points at — the brief doesn't say which time — low.
- PcFreshness adds "on 8 Dec" when the last sync wasn't today, and says "The club PC hasn't sent its records yet. Takings will appear when it's back online." when it never caught up — the exact copy has no wording for these — low.
- "Today" and the month presets use the business day, so at 12:30 AM "Today" is still last night; "This month" ends today, not at month end (matches the brief's CSV filename) — low.
- a range that ends before it starts is closed up to the date just changed; ranges are capped at 366 days; unreadable dates go back to the default — the brief has no rule — low.
- CSV cells are quoted only when needed and text starting with =, +, @ or a non-numeric - gets a leading ' so buyer names can't run as spreadsheet formulas — security — none.
- admin.css added as a Vite entry and loaded by a HEAD_END render hook (Filament has no theme here) — needed for the report layout; the deploy already runs npm run build — low.
- index added on play_sessions(club_id, started_at) too, for the sessions count — none.

### Task 13

- ReadOnlyResource base denies create, edit and delete for bills, bookings and cash counts; booking cancel is a separate action that goes through CancelBooking — PC-owned rows are never edited on the website — none.
- date filters on bills, bookings and cash counts are by business day (BusinessDayFilter, using DayRange) on opened / start / counted time — matches the reports — low.
- booking search matches the code or the phone's digits (91 prefix dropped, 4+ digits); bill search matches the invoice number or a session's customer name — the spec's "date" search is the date filter — low.
- the cancel modal tells the owner the customer isn't messaged automatically (WhatsApp comes in step 7) — low.
- the freshness banner shows on bills, bookings and cash counts pages too — they show PC data — none.

### Task 14

- TodaySummary also returns 'day' (Y-m-d business date) — the 12:30 AM test needs to see which day it counted — none.
- the PC line says "not in touch" when the PC hasn't been seen for 60 s, and "nothing sent yet" when it never caught up; it's the page subheading — the brief only gave the online wording — low.
- a playing table shows its time and café so far ("playing 0:42 (₹252)"); a free table shows its next booking — matches the spec sketch — low.
- CashCount::differenceText() moved to the model, used by the cash counts list and Home — none.

### Task 15

- browser check also drives the counter's Pay out cash as staff and checks staff get 403 on /admin — covers T10 and T1 in a real browser — none.
- README demo walk-through ends by pointing at /admin Takings, Bills, GST report — none.

### Final review

- GST report by invoice (calendar) date, not business day — reverses plan T12's "12:30 AM bill in the night before" for GST only: invoices print the calendar date and take that date's financial-year number, and GST returns go by invoice date; takings keep business days — cost if wrong: the owner sees GST and takings differ by after-midnight bills (the GST page says why).

## Bugs found and fixed after the tasks

- **Saving an owner page signed the owner out** (found by the Task 15 browser check; since Task 1). The panel's whole middleware list was marked persistent, so every Livewire request ran the session and cookie middleware a second time, started a fresh session and signed the user out. It affected every Livewire action in a real browser, the counter's too, though the automated tests could not see it. Now only the cloud-mode check and the owner sign-in check re-run on Livewire requests. Pinned by "re-runs only the sign-in checks on Livewire requests, not the session and cookie middleware" and the browser check.
- **The Windows build failed from the café menu task on** because its PHP had no GD extension, which the photo tests need. GD is now installed there, and the README lists it.
- **The GST report put after-midnight invoices in the previous day** (final review). See the last decision above. Pinned by two GST report tests and a page note.

## Left for later

- A full-resolution phone photo (about 24 megapixels and up) may run out of PHP memory while it's resized, if the host allows PHP only 128 MB; the owner sees an error box. Normal 12-megapixel phone photos are fine.
- The takings page shows table time, café and discounts, but not the round-off, so those don't add up to takings exactly (by under ₹1 a bill).
