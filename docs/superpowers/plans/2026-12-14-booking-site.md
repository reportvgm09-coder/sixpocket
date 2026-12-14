# Booking Site Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let customers book a table or PS5 from their phone at sixpocket.in, from a live 3D map of the club, with no account and no double bookings. Give the counter what it needs to receive those bookings: the booked state, check-in, no-shows, clash warnings, moving a booking and phone bookings.

**Architecture:**
- **Rules:** the booking rules are plain PHP classes in `app/Booking/`. Each is tested on its own:
  - `OpeningHours` works out business days, including nights past midnight.
  - `Availability` works out which start times and durations are free. It is the only place that decides availability.
  - Actions such as `CreateBooking` and `CancelBooking` run in a transaction. They lock the rows they claim and check again once the lock is held, the same pattern as `app/Counter/`.
- **Customer site:** server-rendered Blade pages, plus one plain JavaScript entry (`resources/js/site.js`). It draws the map and runs the booking sheet against three JSON endpoints:
  - `GET /api/live`
  - `GET /api/availability`
  - `POST /api/bookings`
- **Counter:** the existing Livewire page gains the booked state, a bookings list, and sheets that call the new booking actions.

**Tech stack:** Laravel 13, PHP 8.3, Livewire 4.4, Pest 4, Vite. Hand-written CSS ported from the prototype. Playwright, which is pre-installed, for the browser check.

**Spec:** `docs/superpowers/specs/2026-12-11-sixpocket-booking-design.md`, sections 5, 6, 7 (bookings parts), 8 (online-booking rule), 10, 11, 13 and 14. The visual reference is `docs/design/prototype/mobile-src.html`.

**Not in this plan:**
- **Owner pages:** editing hours, rules, stations, prices and the menu, and blocking a phone number. Until they exist, the booking rules are read from `config/sixpocket.php` (ruling below) and hours from the seeded tables.
- **Nightly backups and the deploy guide:** these come with launch.

## Global Constraints

**Booking rules** (spec 5.5). They go in `config('sixpocket.booking')`:
- `window_days` 3
- `staff_window_days` 30
- `step_minutes` 30
- `durations` [60, 90, 120, 180]
- `min_minutes` 60
- `max_upcoming_per_phone` 2
- `grace_minutes` 15
- `walkin_hold_minutes` 60
- `soon_minutes` 60, for the map
- `counter_due_minutes` 30, for the counter's Booked state

**Times**
- Asia/Kolkata throughout, and the database stores local times.
- A business day runs from opening to closing, even past midnight.
- A booking can't end after closing.
- Online start times must be later than now.

**Availability** (spec 6.1). A station is busy over `[start, end)` for:
- a `booked` booking until its start plus grace; after that it no longer blocks
- a running session: until its expected end if that is later than now, otherwise until now plus 60 minutes
- a block: until its end, or forever if it has none
- an inactive station: always busy
- outside opening hours: busy

Checked-in, completed, cancelled and no-show bookings never block.

**Locking:** every write that claims station time locks the station rows in id order, then the customer row, and checks again inside the transaction.

**Money:** a booking's price is `round(rate × minutes / 60)` in paise. Prices include GST.

**Exact customer copy** (spec 5.4):
- Taken: "Someone just booked that time."
- Limit: "This number already has 2 upcoming bookings. Call or WhatsApp us to book more."
- Rate limited: "Too many tries. Please wait a few minutes or call us."
- Nothing free: "No free times left on this day. Try another day, or pick 'Any'."
- Held: "Your table is held for 15 minutes after the start time."

**Privacy:** no customer name or phone number ever appears on a public page or public endpoint, except the customer's own booking page.

**Front end**
- No 3D library and no model files on the customer site.
- The homepage's first load is at most 250 KB transferred.
- Buttons are at least 44 px tall.
- When the phone asks for reduced motion, the animations stop.
- Status is always written in text, never shown by colour alone.
- The page works without JavaScript and shows "Call or WhatsApp to book".

**Booking codes**
- Format: `SP-` followed by 4 characters from `23456789ABCDEFGHJKMNPQRSTUVWXYZ`.
- Unique in the database.
- A booking page needs both the code and a 40-character token.

**Rulings made while planning** (the spec leaves these open):
- **Booking rules live in config until the owner pages add the settings table.** Cost if wrong: one small move later.
- **Placeholder opening hours:** 11 AM to 1 AM every day. The seeder only adds missing rows. The client still has to confirm the real hours (spec 17).
- **Check-in sets the expected end to check-in time plus the booked minutes.** The timer starts at check-in, so a late arrival still gets their full time. The counter's overrun warning covers a clash with the next booking.
- **Staff move a booking to another table at the same time.** Moving to another time is done by cancelling and making a phone booking. The action takes an optional new start, for later use.
- **Customers removed after 12 months** keep their bookings, with the name "Removed" and no phone number. Bills keep their customer name, because tax invoices must be kept.

## Review Focus

These are the inputs most likely to cause trouble. Each test lives in the task named.

1. **Two people press Book for the same slot at once**, including "Any" with one table left. Exactly one booking is made. The other gets "Someone just booked that time." Tests in Task 3 (in order) and Task 10 (real locks on MariaDB).
2. **Late nights past midnight.**
   - At 12:40 AM, "Today" is still the night in progress.
   - A 12:30 AM start sits under "After midnight".
   - No booking runs past closing.
   - Tests in Tasks 1 and 2.
3. **A walk-in that is open-ended or running over, next to a booking.**
   - The site never offers that station before now plus 60 minutes.
   - The counter warns on Start and on an overrun.
   - Tests in Tasks 2 and 9.
4. **A double submit or a network retry.** The same `request_token` returns the same booking. It never makes a second booking or counts against the 2-booking limit. Test in Task 3.
5. **Guessing a booking link, or reading the public endpoints.**
   - The code alone, or a wrong token, gives 404.
   - `/api/live` and `/api/availability` contain no names or phone numbers.
   - Tests in Task 4.

---

### Task 1: Booking data, opening hours and business days

**Files:**
- Create migrations:
  - `database/migrations/2026_12_15_000001_create_booking_tables.php`, for `customers`, `bookings`, `opening_hours` and `special_days`, plus `play_sessions.booking_id`
  - `…_000002_add_contact_details_to_clubs.php`, for `phone`, `whatsapp` and `maps_url`
- Create models: `app/Models/{Customer,Booking,OpeningHour,SpecialDay}.php`
- Create `app/Booking/{BookingRules,OpeningHours}.php`
- Modify:
  - `config/sixpocket.php`, adding the `booking` array
  - `database/seeders/ClubSetupSeeder.php`, adding the hours
  - `database/seeders/DemoSeeder.php`, adding demo contact details
  - `app/Models/{Club,PlaySession}.php`, adding relations
- Test: `tests/Feature/Booking/OpeningHoursTest.php`

**Interfaces:**
- **`customers`:** `phone` (nullable, unique, `+91…`), `name`, `blocked_at` (nullable).
- **`bookings`:**
  - `club_id, station_id, customer_id`
  - `code` (unique) and `access_token` (unique, 40 characters)
  - `source`: online or phone
  - `mode`: nullable
  - `starts_at, ends_at, quoted_paise`
  - `status`: booked, checked_in, completed, cancelled or no_show
  - `checked_in_at, cancelled_at, cancel_reason, cancelled_by`
  - `play_session_id`, `created_by` (nullable), `created_ip`
  - `request_token` (nullable, unique)
  - indexes on `(station_id, starts_at)` and `(club_id, status, starts_at)`
- **`Booking`:**
  - constants `BOOKED, CHECKED_IN, COMPLETED, CANCELLED, NO_SHOW`
  - casts: `mode` to `PlayerMode`, and the times as immutable datetimes
  - `minutes(): int`
  - `url(): string`, the `booking.show` route with `k`
  - relations `station, customer, session`
  - generates `access_token` (40 alphanumeric characters) on create
- **`opening_hours`:** `club_id, weekday` (0 is Sunday, as Carbon's `dayOfWeek`), `opens_at, closes_at` (time), `closed`. Unique on `(club_id, weekday)`.
- **`special_days`:** `club_id, date, closed, opens_at, closes_at` (nullable), `note`. Unique on `(club_id, date)`.
- **`BookingRules::current(): BookingRules`:** a readonly class with int properties named as in Global Constraints, plus `array $durations`.
- **`OpeningHours` (static):**
  - `forDate(Club, CarbonInterface $date): ?array{opens: CarbonImmutable, closes: CarbonImmutable}`. Closing is the next day when `closes_at <= opens_at`. A special day replaces the weekday. Gives `null` when closed.
  - `businessDate(Club, CarbonInterface $now): CarbonImmutable`, which is yesterday while yesterday's hours are still running
  - `isOpen(Club, $now): bool`
  - `statusLabel(Club, $now): string`, giving "Open now", "Closed · opens 4 PM", "Closed · opens tomorrow 11 AM" or "Closed · opens Mon 11 AM", looking up to 7 days ahead
  - `bookableDates(Club, $now, int $days): list<CarbonImmutable>`, starting at the business date

- [ ] **Step 1: Write failing tests**, with the time frozen in IST:
  - `it('runs a night past midnight as one business day')`: on Fri 11 Dec 2026, hours 11:00–02:00 give opens `2026-12-11 11:00` and closes `2026-12-12 02:00`.
  - `it('keeps the night in progress as today after midnight')`: at `2026-12-12 00:40`, `businessDate` is 11 Dec. At `02:10` it's 12 Dec.
  - `it('uses a special day instead of the weekday')`: a closed special day gives `null`. A special day of 16:00–23:00 gives those hours.
  - `it('labels when the club opens next')`: at 09:00 it gives "Closed · opens 11 AM". On a closed day it names the next day.
  - `it('lists today and the next two business days')`: at `2026-12-12 00:40`, it gives 11, 12 and 13 Dec.
  - `it('seeds 11 AM to 1 AM on every weekday without overwriting')`: seed, change Monday, seed again, and Monday keeps the change.
- [ ] **Step 2: Run** `./vendor/bin/pest tests/Feature/Booking/OpeningHoursTest.php`. Expected: FAIL, the classes are missing.
- [ ] **Step 3: Implement the migrations, models, config and `OpeningHours`.** `DemoSeeder` adds:
  - phone `+919876543210`
  - WhatsApp `919876543210`
  - a maps URL on `https://maps.google.com/?q=…`

  All of these are marked demo in the README.
- [ ] **Step 4: Run all tests.** Expected: PASS.
- [ ] **Step 5: Commit** with the message "Booking data, opening hours and business days".

### Task 2: Availability

**Files:** Create `app/Booking/Availability.php`. Test: `tests/Feature/Booking/AvailabilityTest.php`.

**Interfaces:**
- `Availability::busy(Station $station, CarbonInterface $from, CarbonInterface $to, CarbonInterface $now, ?int $ignoreBookingId = null): list<array{0: CarbonImmutable, 1: CarbonImmutable}>`
  - Gives the busy intervals overlapping the window, following the Global Constraints rules.
- `Availability::startTimes(Club $club, Game $game, ?Station $station, CarbonInterface $date, CarbonInterface $now): list<array{at: CarbonImmutable, max_minutes: int, after_midnight: bool}>`
  - Candidates run every `step_minutes` from opening.
  - A start is kept when it is later than now and some station (the given one, or any active station of the game) is free from it for at least `min_minutes`.
  - `max_minutes` is the longest free run across those stations, up to the end of closing time and the largest duration.
- `Availability::freeStation(Club $club, Game $game, ?Station $station, CarbonInterface $start, CarbonInterface $end, CarbonInterface $now, ?int $ignoreBookingId = null): ?Station`
  - Gives the given station, or else the lowest-numbered active station of the game, that is free over the whole range and inside the opening hours of the start's business day.
- `Availability::durationsFor(int $maxMinutes): list<int>`

- [ ] **Step 1: Write failing tests.** Use `readyClub()`, hours 11:00–01:00, and now = Thu 10 Dec 2026, 19:42:
  - `it('offers only times after now, every 30 minutes, until an hour before closing')`: Snooker 2 today gives 20:00 first and 00:00 last, with 00:00 flagged `after_midnight`.
  - `it('hides times a booking takes and limits durations before the next one')`: a booking on Snooker 2 from 21:00 to 22:00 removes 21:00 and 21:30. 20:00 gets `max_minutes` 60. 20:30 isn't offered, because 30 free minutes is under the 1-hour minimum.
  - `it('stops blocking a booking nobody checked in after the grace period')`: a booking at 19:20 with now at 19:36 (past 19:35) leaves 20:00 free with `max_minutes` 180.
  - `it('holds an open-ended walk-in for the next hour')`: a session started at 19:00 with no end makes the first time 21:00, the first slot on the 30-minute grid after now plus 60.
  - `it('holds a walk-in until its expected end, then rolls an hour on')`: an expected end of 20:30 makes the first time 20:30. With now at 20:45 and the expected end passed, the first time is 22:00.
  - `it('treats blocks and switched-off stations as busy')`.
  - `it('shows a time for Any when one table of the game is free')`, and `freeStation` picks Snooker 1 before Snooker 2.
  - `it('frees the station as soon as a session stops')`.
  - `it('offers nothing on a closed special day')`.
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement**, with one query per kind (bookings, sessions, blocks) for the stations involved. Sort the intervals, and walk the candidate starts.
- [ ] **Step 4: Run all tests.** Expected: PASS.
- [ ] **Step 5: Commit** with the message "Availability: free start times, durations and station choice".

### Task 3: Creating and cancelling bookings

**Files:**
- Create `app/Booking/{BookingRequest,CreateBooking,CancelBooking,BookingException,BookingCode}.php`
- Modify `app/Counter/StopSession.php`, which marks the linked booking `completed`
- Test: `tests/Feature/Booking/CreateBookingTest.php`, `tests/Feature/Booking/CancelBookingTest.php`

**Interfaces:**
- `BookingRequest`, readonly: `Game $game, ?int $stationId, ?PlayerMode $mode, CarbonImmutable $date, CarbonImmutable $startsAt, int $minutes, string $name, string $phone, string $source = 'online', ?User $by = null, ?string $ip = null, ?string $requestToken = null`
- `BookingException extends RuntimeException`, with `public readonly string $reason` (`taken|limit|blocked|invalid|closed`) and `public readonly ?string $field`
- `CreateBooking::handle(Club $club, BookingRequest $r, CarbonInterface $now): Booking`
- `CancelBooking::handle(Booking $b, CarbonInterface $now, ?User $by = null, ?string $reason = null): Booking`
  - **Customers** (`$by` is null) can cancel only before `starts_at`.
  - **Staff** can cancel a `booked` or `no_show` booking at any time.
- `BookingCode::generate(): string`

**Validation order and messages** (each throws `invalid`, naming the field):
- **name:** "Enter your name (2 to 40 letters)."
- **phone:** "Enter a 10-digit mobile number."
- **minutes:** must be one of the durations.
- **startsAt:** must be on the step from opening and inside the date's hours, and its end must be by closing. Otherwise: "Pick one of the times shown."
- **Online booking window:** a date outside it gives "Bookings open 3 days ahead." For phone bookings the window is `staff_window_days`.
- **Closed date:** `closed`, "We're closed that day."
- **Past start:** "That time has passed."
- **Blocked customer:** `blocked`, "Please call us to book."

**What `handle` does:**
1. A `request_token` that already exists returns that booking unchanged.
2. Inside the transaction, lock the stations of the game in id order. Then do `firstOrCreate` on the customer by phone, lock the customer row and update the name.
3. Online only: if there are `max_upcoming_per_phone` bookings that are `booked` with `starts_at + grace > now`, throw `limit`.
4. `freeStation` gives null: throw `taken`.
5. Create the booking. Retry the code up to 5 times if it collides. Log `booking.created` in the activity log.

- [ ] **Step 1: Write failing tests:**
  - `it('books a table and quotes the price')`: Snooker 2, 21:00, 120 min, gives status `booked`, `quoted_paise` 72000, a code matching `/^SP-[2-9A-HJKMNP-Z]{4}$/` and a 40-character token.
  - `it('gives "Any" the lowest-numbered free table')`.
  - `it('refuses a slot someone else just took')`: it throws `taken` with "Someone just booked that time." and leaves one booking for the slot.
  - `it('refuses a third upcoming booking for one number online, but not by phone')`.
  - `it('returns the same booking for a repeated request token')`: the count stays 1, and a later different booking is still allowed.
  - `it('ignores a no-show when counting upcoming bookings')`.
  - `it('checks the name, number, duration and time')`: a dataset covering each message above.
  - `it('refuses a booking that would run past closing')`.
  - `it('lets staff book a phone caller 30 days ahead')`.
  - `it('refuses a number the owner blocked')`.
  - `it('lets a customer cancel before the start, frees the slot, and refuses after it')`.
  - `it('lets staff cancel with a reason, and logs it')`.
  - `it('completes the booking when its session stops')`.
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run all tests.** Expected: PASS.
- [ ] **Step 5: Commit** with the message "Create and cancel bookings, with locks and the 2-per-number limit".

### Task 4: Public JSON endpoints and the booking page

**Files:**
- Create:
  - `app/Booking/LiveFloor.php`
  - `app/Http/Controllers/Site/{LiveController,AvailabilityController,BookingController}.php`
  - `resources/views/site/booking.blade.php`
  - a minimal `resources/views/components/layouts/site.blade.php`, which Task 5 styles
- Modify:
  - `routes/web.php`
  - `app/Providers/AppServiceProvider.php`, adding the `bookings` rate limiter
- Tests: `tests/Feature/Site/{LiveApiTest,AvailabilityApiTest,BookingApiTest,BookingPageTest}.php`

**Interfaces:**
- **`LiveFloor::for(Club, $now)`** returns `array{open: array{open: bool, label: string}, stations: list<array{id: int, state: 'in_use'|'soon'|'free'|'off', note: string, mode: ?string}>}`. The notes:
  - "Free at 8:40 PM" when an expected end is set and later than now; "In use" otherwise
  - "Booked at 8:30 PM" when a booked booking starts within `soon_minutes` or is still in its grace period
  - "Free now"
  - "Not available" for a block or a switched-off station
- **`GET /api/live`:** the `LiveFloor` result. Cached under the key `live:{club}:{floor(now/5)}` for 10 seconds, with `Cache-Control: no-store`.
- **`GET /api/availability?game=&station=&mode=&date=Y-m-d`** returns `{date, times: [{at, label: "7:30 PM", after_midnight, max_minutes}], durations: [...], message?}`.
  - A bad parameter gives 422.
  - A date outside the window gives 422.
  - A closed day gives `times: []` with the message "We're closed that day."
- **`POST /api/bookings`:**
  - **Fields:** `game, station` (id or `any`), `mode, date, at` (`Y-m-d H:i`), `minutes, name, phone, website` (the honeypot), `request_token`.
  - **201:** `{code, url, ics_url, station, when, minutes, price, whatsapp_text, maps_url}`.
  - **422:** `{error: reason, message, field?}`. A filled honeypot gives 422 with the reason `invalid` and creates nothing.
  - **429:** `{error: 'throttled', message}`, with the rate-limited message.
  - **Rate limits** (the limiter `bookings`): 10 an hour per IP, and 6 an hour per normalised phone number.
  - CSRF applies, using the `X-CSRF-TOKEN` header from a meta tag.
- **`GET /b/{code}?k=`** (`booking.show`):
  - **Shows:** the station, date, time, duration, price, status, the held line, and Share on WhatsApp, Directions and Add to calendar.
  - **Cancel booking:** a button while the booking can be cancelled. It goes to `POST /b/{code}/cancel` (`booking.cancel`) with `k`, and redirects back with "Booking cancelled."
  - **Search engines:** `X-Robots-Tag: noindex`.
- **`GET /b/{code}/calendar.ics?k=`** (`booking.ics`) gives a VEVENT with the IST times, the summary "Snooker 2 at The Six Pocket" and the booking URL.

- [ ] **Step 1: Write failing tests:**
  - **Live:** each state and note appears. The JSON contains no customer name or `+91`. The open label is right.
  - **Availability:** the times match `Availability`. A bad game gives 422. A date outside the window gives 422. A closed day gives the message.
  - **Bookings:**
    - 201 with a code, and the booking exists.
    - Taken gives 422 with the exact message.
    - The limit gives 422.
    - The honeypot gives 422 and no booking.
    - The 11th try from one IP gives 429 with the exact message.
    - A CSRF token is required.
  - **Booking page:**
    - A wrong or missing token gives 404.
    - The right one shows the details and the status.
    - Cancel works before the start, and the button is hidden after it.
    - The `.ics` file has `DTSTART;TZID=Asia/Kolkata:20261210T210000`.
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run all tests.** Expected: PASS.
- [ ] **Step 5: Commit** with the message "Live floor, availability and booking endpoints; booking page with cancel and calendar".

### Task 5: Homepage, menu and privacy pages (server-rendered)

**Files:**
- Create:
  - `app/Http/Controllers/Site/{HomeController,MenuController}.php`
  - `resources/views/site/{home,menu,privacy}.blade.php`
  - `resources/views/site/partials/*.blade.php`, for the header, cards, prices, café, visit and footer
  - `resources/css/site.css`
  - `resources/images/{pool-top,pool-top-h,man-shot,man-sitside,man-sitback}.webp`, copied from `docs/design/assets/`
- Modify: the site layout from Task 4, `routes/web.php` (`/` and `/menu`, plus `/privacy` as a view route), `vite.config.js`, and remove `resources/views/home.blade.php`.
- Test: `tests/Feature/Site/{HomePageTest,MenuPageTest}.php`

**What it renders:** the prototype's sections (spec 5.1), filled from the database:
- **Header:** the status pill from `OpeningHours::statusLabel`.
- **Map:** an empty `#floor` container with `data-*` hooks.
- **Station cards:** one per active station, server-rendered from `LiveFloor`, with the state in text and the note.
- **Price tapes and price cards:** from `rates`. PS5 shows both prices.
- **Café row:** up to 8 menu items that are `on_website` and `available`, plus a link to `/menu`.
- **Visit:** the address, hours text built from `opening_hours`, and Call, WhatsApp and Directions buttons, each shown only when its field is set.
- **Footer:** the privacy link.
- **Search basics:** the title, meta description and LocalBusiness JSON-LD (name, address, telephone and openingHours, when known).
- **`<script type="application/json" id="sp-data">`:** the stations' map geometry, names, games and rates, the live state, the bookable dates, and the CSRF token.
- **`<noscript>`:** "Call or WhatsApp to book".

**CSS:** port `site.css` from the prototype's `<style>` (prototype lines 8–355). Drop the demo-only rules. The fonts come from `base.css`.

**Desktop (spec 5.1):** the same single column, centred, up to 520 px wide. The booking sheet becomes a panel on the right.

**`/menu`:** categories in order, with the items that are `on_website`, each with its price and veg mark. An unavailable item shows "Not available today".

- [ ] **Step 1: Write failing tests:**
  - **The homepage:**
    - It lists all six stations in map order, with their state text.
    - It shows "₹360", "₹180", "₹200" and "₹250" from the rates.
    - It shows "Closed · opens 11 AM" at 9 AM.
    - It hides Call and WhatsApp when the club has no number.
    - It has the JSON-LD.
    - It never shows a booked customer's name.
  - **The menu:** it groups items by category, and leaves out items that aren't `on_website`.
  - **The privacy page:** it returns 200 and says what is collected and for how long.
- [ ] **Step 2: Run, and expect FAIL.**
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run all tests.** Expected: PASS.
- [ ] **Step 5: Commit** with the message "Customer homepage, menu and privacy pages".

### Task 6: The live map and the booking sheet (front end)

**Files:**
- Create:
  - `resources/js/site.js` (the entry)
  - `resources/js/site/{map,actors,sheet,api}.js`
  - `tests/Browser/booking-flow.mjs`
- Modify: `vite.config.js`, `resources/views/site/home.blade.php` (the sheet markup, ported from prototype lines 446–511) and `resources/css/site.css`.

**What to build** (port from the prototype's script, lines 513–863, keeping its look and motion):
- **`map.js`:** builds the room from `sp-data`:
  - the tables, balls, PS5 bays, café counter and entry, using the prototype's `tableHTML`, `bayHTML` and `mount`
  - applies the states: lamp on, player and screen for `in_use`; amber dot for `soon`; dimmed for `off`
  - polls `/api/live` every 20 s only while the tab is visible and the map is on screen (an IntersectionObserver), and updates the map and the cards
  - filter chips
- **`actors.js`:** the sprite-sheet player and the rolling cue ball (the prototype's `MAN`, `timeline`, `place` and `tick`). It does nothing when `prefers-reduced-motion` is set.
- **`sheet.js`:** the booking steps from spec 5.4:
  - **Step 1:**
    - date chips from `sp-data`
    - times from `/api/availability`, grouped under "After midnight" where flagged
    - the free count and durations from `max_minutes`
    - the live price
    - the nothing-free message, with Continue disabled
  - **Step 2:** name, a mobile field with `inputmode="numeric"`, the summary, the honeypot and the privacy line.
  - **Step 3:**
    - the code, details and the held line
    - Share on WhatsApp (`https://wa.me/?text=`), Directions and Add to calendar
    - the close-up's lights flicker on
  - **Opening:** `?book=snooker-1` opens the sheet with that station chosen.
  - **A new `request_token`:** made with `crypto.randomUUID()` each time step 2 is entered.
  - **Errors:**
    - Taken refreshes the times, returns to step 1 and keeps the name and number.
    - The limit shows Call and WhatsApp.
    - A network failure keeps the details for a retry.
- **`api.js`:** `fetch` wrappers that send the CSRF header and parse the JSON errors.
- **`tests/Browser/booking-flow.mjs`:** run with `node tests/Browser/booking-flow.mjs http://127.0.0.1:8000`. At 390 × 844 it:
  - loads the homepage and records the bytes transferred, failing over 250 KB
  - taps Snooker 2 on the map and books the first free time
  - checks the code appears
  - books the same slot from a second page, which was opened before the first booking, and expects "Someone just booked that time."
  - fails on any console error

- [ ] **Step 1: Build:** `npm run build`. Expected: no errors, and a `site` entry in the manifest.
- [ ] **Step 2: Run the browser check** against `php artisan serve` with `DemoSeeder`, at 390 × 844 and at 1280 wide. Expected: both flows pass, under 250 KB, no console errors.
- [ ] **Step 3: Look at the screenshots** of the home, each sheet step, the confirmation and the booking page against the prototype. Fix any differences.
- [ ] **Step 4: Run all Pest tests.** Expected: PASS.
- [ ] **Step 5: Commit** with the message "Live 3D floor map and booking sheet".

### Task 7: No-shows and customer data retention

**Files:**
- Create:
  - `app/Booking/MarkNoShows.php`
  - `app/Console/Commands/{MarkNoShowsCommand,PruneCustomersCommand}.php`
- Modify: `routes/console.php`, scheduling `bookings:mark-no-shows` every minute and `customers:prune` daily at 03:10.
- Test: `tests/Feature/Booking/SchedulerTest.php`

**Interfaces:**
- `MarkNoShows::run(Club $club, CarbonInterface $now): int` marks every `booked` booking with `starts_at + grace <= now` as `no_show`, and logs each one.
- `customers:prune` removes the name and phone number of any customer whose last booking ended more than 12 months ago. It sets the name to "Removed" and the phone to null.

- [ ] **Step 1: Write failing tests:**
  - It marks a no-show at start plus 15 minutes, not at 14.
  - It leaves checked-in and cancelled bookings alone.
  - Prune removes the details after 12 months and keeps a recent customer.
  - Both commands are in the schedule.
- [ ] **Step 2: Run, and expect FAIL.** **Step 3: Implement.** **Step 4: Run all tests, and expect PASS.** **Step 5: Commit** with the message "Mark no-shows every minute; remove old customer details".

### Task 8: Counter: bookings on the board, check-in, no-shows and cancelling

**Files:**
- Create `app/Counter/{CheckInBooking,MarkNoShow}.php`
- Modify:
  - `app/Counter/CounterBoard.php`
  - `app/Counter/SessionCharges.php`, for the booked-time minimum
  - `app/Livewire/Counter.php`
  - `resources/views/livewire/counter.blade.php`
  - `resources/views/livewire/counter/card.blade.php`
  - `resources/js/counter.js`
  - `resources/css/counter.css`
- Create the views `resources/views/livewire/counter/{bookings,booking-sheet}.blade.php`
- Tests: `tests/Feature/Counter/{BookingActionsTest,CounterBoardTest,CounterPageTest}.php`

**Interfaces:**
- **`CounterBoard::for`** adds:
  - **The `booked` state:** the station is free, and a booked booking starts within `counter_due_minutes` or is still in its grace period. It comes with `booking: {id, code, customer, phone, starts_at, ends_at, mode, source, no_shows}`.
  - **`next`:** the station's next booked booking today, for free and in-use cards.
  - **`overrun`:** an in-use station with a booking due within 30 minutes.
  - **`bookings`:** today's business-day bookings sorted by start, each with its status.
  - **`latest_online_id`.**
- **`CheckInBooking::handle(Booking, User, CarbonInterface $now, bool $confirmNoShow = false): PlaySession`:**
  - It works for a `booked` booking, or a `no_show` booking with `$confirmNoShow`. Otherwise it refuses: "Mark this no-show as arrived?"
  - `Locks::freeStation`, then it starts a session the same way `StartSession` does: the bill named after the customer, the booking's mode, `booking_id`, and the expected end at now plus the booked minutes.
  - It sets the booking to `checked_in`, fills in `checked_in_at` and `play_session_id`, and logs it.
- **`MarkNoShow::handle(Booking, User): void`:** an early no-show.
- **`SessionCharges::lines`** uses a minimum of `max(config minimum, booking minutes)` when the session has a booking.
- **Livewire:**
  - `checkIn(int $bookingId, bool $confirm = false)`
  - `openBooking(int $bookingId)`
  - `cancelBooking()`, which uses the property `cancelReason`
  - `noShow(int $bookingId)`
  - `openBookings()`
- **Counter screen:**
  - The booked card's main button is **Check in**: one tap.
  - The top bar gets a **Bookings** tab showing the count of today's upcoming bookings.
  - A number with 2 or more no-shows is flagged.
  - A new online booking plays a short tone through WebAudio and shows a toast. The tone plays when `latest_online_id` rises above the id kept in `localStorage`.

- [ ] **Step 1: Write failing tests:**
  - The board shows `booked` 30 minutes before the start and not 31.
  - Check in starts the session with the customer's name and the PS5 double rate, and the booking becomes `checked_in`.
  - Checking in on an in-use station is refused.
  - A no-show needs confirmation.
  - A booked 2-hour session stopped after 80 minutes bills 120 minutes (₹720 for snooker).
  - Cancel with a reason frees the slot.
  - The page shows the Bookings tab and the Check in button. One `checkIn` call starts the timer.
- [ ] **Step 2: Run, and expect FAIL.** **Step 3: Implement.** **Step 4: Run all tests, and expect PASS.** **Step 5: Commit** with the message "Counter: booked state, check-in, no-shows, today's bookings".

### Task 9: Counter: clash warning, moving a booking, phone bookings

**Files:**
- Create `app/Counter/{BookingClash,MoveBooking}.php`
- Modify:
  - `app/Counter/StartSession.php`, adding the clash check and `bool $allowClash = false`
  - `app/Livewire/Counter.php`
  - `resources/views/livewire/counter/start-sheet.blade.php`
  - `resources/views/livewire/counter/booking-sheet.blade.php`
- Create `resources/views/livewire/counter/phone-sheet.blade.php`
- Test: `tests/Feature/Counter/{ClashAndPhoneTest,CounterPageTest}.php`

**Interfaces:**
- **`BookingClash extends CounterException`:**
  - carries `public readonly Booking $booking` and `public readonly ?Station $alternative`
  - the alternative is a station of the same game that is free for the booking's whole window
  - the message is "Amit has booked Snooker 1 at 8:30 PM."
- **`StartSession`** throws `BookingClash` when the session's hold, `[now, expectedEnd ?? now + walkin_hold)`, overlaps a booked booking on the station, unless `$allowClash` is set.
- **`MoveBooking::handle(Booking, Station $to, User, CarbonInterface $now, ?CarbonInterface $startsAt = null): Booking`:**
  - It needs the same game.
  - It locks both stations in id order.
  - `freeStation` ignores the booking itself.
  - It logs the move.
- **Livewire:**
  - **Start sheet:** a clash shows three buttons:
    - "Move {name}'s booking to {alt}", when there is an alternative
    - "Start until {time}"
    - "Start anyway"
  - **Booking sheet:** "Move to …" buttons for free stations of the same game.
  - **Phone booking sheet:** reached from the top bar and from a free card's menu. It has:
    - game and station (or Any)
    - a date input, today to 30 days ahead
    - the times from `Availability`
    - durations, name and mobile
  - **Saving a phone booking:** it calls `CreateBooking` with the source `phone` and the staff member, and toasts the code.

- [ ] **Step 1: Write failing tests:**
  - Start with an open end, 40 minutes before a booking, throws a clash naming the booking and the free Snooker 2.
  - Start until the booking's start doesn't clash.
  - Start anyway works.
  - Moving to a station that's busy is refused.
  - Move then start works in one Livewire flow.
  - A phone booking ignores the 2-per-number limit and appears in today's list.
- [ ] **Step 2: Run, and expect FAIL.** **Step 3: Implement.** **Step 4: Run all tests, and expect PASS.** **Step 5: Commit** with the message "Counter: clash warning, move booking, phone bookings".

### Task 10: Real locks on MariaDB, README, final browser check

**Files:**
- Create `tests/Feature/Booking/LockingTest.php`
- Modify `README.md` and `phpunit.xml`, if needed for a second connection

**What to do:**
- **`LockingTest`:** runs when the default connection is MySQL or MariaDB, and otherwise is marked skipped with the reason "needs MySQL or MariaDB".
  1. A second connection opens a transaction, locks Snooker 2's row and inserts a booking for 21:00, uncommitted.
  2. `CreateBooking` on the default connection, with `innodb_lock_wait_timeout=1`, fails waiting for the lock.
  3. After the second connection commits, `CreateBooking` throws `taken`.
  4. One booking exists.
- **Run the whole suite once against MariaDB** to catch SQLite-only assumptions:
  ```bash
  DB_CONNECTION=mariadb DB_DATABASE=sixpocket_test ./vendor/bin/pest
  ```
- **README:**
  - the booking site
  - where the hours and rules live until the owner pages
  - the cron line
  - how to run the browser check and the MariaDB run
- **Run `tests/Browser/booking-flow.mjs` again**, together with a counter check-in in the browser.

- [ ] **Step 1: Write the locking test, and run it on MariaDB.** Expected: PASS. On SQLite: skipped, with the reason given.
- [ ] **Step 2: Run the full suite on MariaDB and on SQLite.** Expected: both PASS.
- [ ] **Step 3: Update the README, run the browser check again, and commit** with the message "MariaDB locking test, README for the booking site".
