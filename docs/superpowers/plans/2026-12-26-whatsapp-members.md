# WhatsApp Messages and Member Login Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Guests book with only a mobile number, members the club adds sign in with a WhatsApp code, and both get their booking messages on WhatsApp.

**Architecture:** The website sends everything through one `WhatsApp` interface to Meta's Cloud API. Booking messages come from comparing each upcoming booking with what its customer was last told, every minute, so the source of a change never matters. Member sign-in is its own cookie and table, separate from staff logins.

**Tech Stack:** Laravel 13, Livewire 4, Filament 5, Pest 4, plain JS on the booking site. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-26-whatsapp-design.md`

## Global Constraints

- Only the website sends or receives WhatsApp (`Mode::isCloud()`). The PC works offline as before.
- Settings come from `.env`: `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_ID`, `WHATSAPP_APP_SECRET`, `WHATSAPP_VERIFY_TOKEN`, `WHATSAPP_API_VERSION` (default `v26.0`). Never in the repo, database, logs or panel. `WHATSAPP_*` joins `cleanup_env_keys` so the installer never carries them.
- Without those settings the site books as today, and member login says "We can't send codes right now. You can still book with your number."
- Limits: code 6 digits, 5 minutes, 5 wrong tries, resend after 30 seconds; 3 codes an hour per number, 10 an hour per connection, 200 sent a day. Member stays signed in 90 days. Login codes kept 1 day, messages 90 days.
- Reminder 2 hours before, skipped if booked less than 3 hours ahead. Temporary failures are retried for 15 minutes.
- Nothing the site returns may reveal that a number belongs to a member: not text, status, or timing.
- Numbers in the database stay 10 digits (`IndianMobile`); `91` is added only when sending.
- TDD; `./vendor/bin/pint --quiet` before each commit; `npm run build` after CSS or JS. Test helper names are unique across `tests/`. No model names in commits or files outside the commit trailer.

## Review Focus

1. A guest types an advert or a link as their name on someone else's number: the message must not carry it. (Task 6)
2. WhatsApp answers too late, so nobody knows if the message went: it isn't sent twice. (Task 6)
3. Membership ended, then given again: a phone signed in before stays signed out. (Task 4)
4. Deleting someone's details also removes the name typed on their bookings, on the PC too. (Task 1)
5. A reply from someone whose WhatsApp hides their number still stops their messages. (Task 7)

---

### Task 1: Guests need only a number

**Files:**
- Create: `database/migrations/2026_12_27_000001_add_guest_details_to_bookings.php` (`guest_name` string(40) nullable, `whatsapp` boolean default true)
- Modify: `app/Booking/{CreateBooking,BookingRequest}.php`, `app/Models/Booking.php`, `app/Sync/BookingMerge.php`, `app/Hub/PhoneBookings.php`, `app/Http/Controllers/Hub/PhoneBookingController.php`, `app/Credit/RemoveCustomerDetails.php`, `app/Livewire/Counter.php`, `counter/phone-sheet.blade.php`, `site/partials/sheet.blade.php`, `resources/js/site/sheet.js`, and every place that shows a booking's `customer->name` (`CounterBoard`, `BookingClash`, `CheckInBooking`, `BookingResource`)
- Test: `tests/Feature/Booking/GuestBookingTest.php`, `tests/Feature/Sync/GuestDetailsSyncTest.php`

**Interfaces:**
- Produces: `BookingRequest::$whatsapp` (bool, default true); `Booking::customerName(): string` — the typed `guest_name`, else the customer's `displayName()`, else "Customer".
- `guest_name` is set only for online bookings. An empty name leaves the customer's stored name alone; a new customer is stored as `Customer::UNNAMED`.
- For `guest_name` and `whatsapp`, the website's copy wins in `BookingMerge`.

- [ ] **Step 1: Write the failing tests** — a booking with only a number succeeds; a one-letter name is still refused; the counter card shows the number when there is no name; an empty name doesn't blank a known one; the answer to a booking contains no stored name; a phone booking still needs a name; **Send on WhatsApp** off is stored, online and offline, and reaches the website; removing a customer's details clears `guest_name` on their bookings, and the PC's copy follows.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite; `npm run build`.
- [ ] **Step 5:** Commit "Booking: guests need only a mobile number".

### Task 2: Members

**Files:**
- Create: `database/migrations/2026_12_27_000002_create_memberships_table.php`, `app/Models/Membership.php`, `app/Members/{MakeMember,EndMembership}.php`
- Modify: `app/Sync/{SyncTables,SyncRow}.php`, `app/Hub/{ApplyPush,HubSnapshot,FullRefresh}.php`, `CreateBooking` (a guest's typed name never changes a member's), `RemoveCustomerDetails`, `Counter.php` and `counter/{customer-sheet,customers-sheet,card,booking-sheet,bookings}.blade.php`, `Customers/{CustomerResource,Pages/ViewCustomer}.php`
- Test: `tests/Feature/Members/{MembershipTest,MembershipSyncTest,MemberOnCounterTest}.php`

**Interfaces:**
- Produces: `memberships`: ULID id, `club_id`, `customer_id`, `added_by`, `ended_by`, `ended_at`, timestamps. No unique index, because the PC and the website may each add the same person.
- Produces: `Membership::current(Club $club, Customer $customer): ?Membership` — the oldest row not ended.
- Produces: `MakeMember::handle(Club $club, Customer $customer, User $by, ?string $name = null): Membership` — returns the current one if there is one; throws `CounterException` without a number ("Add their mobile number first.") or a name ("Enter their name first."). `EndMembership::handle(Club $club, Customer $customer, User $by): void` ends every open row; owner only, website only.
- Sync: `memberships` is in `UP`, `BOTH` and `CUSTOMER_LINKED`. The PC only adds: a push for a row the website already has is ignored. `FullRefresh` adds and updates, never replaces, and skips unsent rows, like `credit_entries`.

- [ ] **Step 1: Write the failing tests** — staff and owner can make a member; twice gives one; no number or no name is refused; staff can't end one, even by calling the action directly; ended then made again gives a new row; made offline on the PC reaches the website; ended on the website reaches the PC, and the PC can't reopen it; made on both sides, then ended once, leaves no current membership; removing details ends it; a guest booking with a member's number keeps the member's name; "Member" shows on the customer sheet, the list, the booking and the playing card; activity log entries `member.added` and `member.ended`.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite.
- [ ] **Step 5:** Commit "Members: added at the counter, ended by the owner".

### Task 3: Sending through WhatsApp

**Files:**
- Create: `app/WhatsApp/{WhatsApp,CloudApi,Template,SendFailed}.php`, `tests/Support/FakeWhatsApp.php`
- Modify: `config/services.php`, `.env.example`, `config/nativephp.php`, `AppServiceProvider`, `tests/Pest.php` (`fakeWhatsApp(): FakeWhatsApp`)
- Test: `tests/Feature/WhatsApp/CloudApiTest.php`

**Interfaces:**
- Produces: `interface WhatsApp { public function ready(): bool; public function send(string $phone, Template $template, ?string $reference = null): string; public function reply(string $to, string $text): void; }` — `send` returns WhatsApp's message id.
- Produces: `Template` with constructors `loginCode(string $code)`, `confirmed(...)`, `reminder(...)`, `changed(...)`, `cancelled(...)`; each names its template (`login_code`, `booking_confirmed`, `booking_reminder`, `booking_changed`, `booking_cancelled`, language `en`) and its values. The link button's value is `{code}?k={token}`.
- Produces: `SendFailed` with `reason` (plain words for the owner) and `kind`: `Retry` (can't connect, 429, 5xx, rate-limit codes), `Never` (not on WhatsApp, template or account problems), `Unknown` (connected, then no answer).
- Requests: `POST https://graph.facebook.com/{version}/{phone id}/messages`, bearer token, 3 seconds to connect, 8 to answer, no redirects. `$reference` travels as `biz_opaque_callback_data`.

- [ ] **Step 1:** Read Meta's current pages for sending templates, authentication templates and error codes; ledger any difference from this plan as a ruling.
- [ ] **Step 2: Write the failing tests** — with `Http::fake`: exact request for each template; `ready()` false when any setting is missing; each error class maps to its kind and reason; the token never appears in an exception or the log; new lines, tabs and runs of spaces in values become one space.
- [ ] **Steps 3–5:** FAIL, implement, PASS; whole suite.
- [ ] **Step 6:** Commit "WhatsApp: sending through Meta's Cloud API".

### Task 4: Member login

**Files:**
- Create: `database/migrations/2026_12_27_000003_create_member_login_tables.php`, `app/Models/{LoginCode,MemberLogin}.php`, `app/Members/{SendLoginCode,CheckLoginCode,CurrentMember}.php`, `app/Http/Controllers/Site/MemberLoginController.php`, `resources/views/site/member/{login,code}.blade.php`
- Modify: `routes/web.php`, `site/partials/header.blade.php`, site CSS
- Test: `tests/Feature/Members/MemberLoginTest.php`

**Interfaces:**
- Produces: `login_codes`: `phone`, `code_hash` nullable, `tries`, `sent_at`, `used_at`. A row is made for a non-member too, with no code, so both behave alike. The browser's session holds the row's id; a code works only in the browser that asked.
- Produces: `member_logins`: `membership_id`, `phone`, `token_hash` (SHA-256), `last_seen_at`, `expires_at`. The cookie `member` (encrypted, HttpOnly, SameSite Lax, Secure on HTTPS, 90 days) holds the token.
- Produces: `CurrentMember::get(Request $request): ?Membership` — null unless the login is unexpired, its membership hasn't ended, and the customer's number is still the one that signed in.
- Routes, `mode:cloud`: `GET|POST /member/login`, `GET|POST /member/code`, `POST /member/logout`.
- The code is sent after the response (`defer`). A `Retry` or `Unknown` failure marks WhatsApp as down for 2 minutes, and the login page then says so to everyone.

- [ ] **Step 1: Write the failing tests** — a member signs in; a non-member's pages are identical, for asking, wrong codes and the sixth try; no message goes to a non-member; expired, used, five-times-wrong and other-browser codes are refused; asking again makes the old code useless; each limit, at the number and one over; not set up and down messages; ended, changed-number and deleted members are signed out at once; ended then made again stays signed out; sign out kills the copied cookie; a member's cookie opens neither `/counter` nor `/admin`; a stopped customer still gets codes; the code is stored only as a hash.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite; `npm run build`.
- [ ] **Step 5:** Commit "Members: sign in with a WhatsApp code".

### Task 5: My account and booking as a member

**Files:**
- Create: `app/Http/Controllers/Site/AccountController.php`, `resources/views/site/member/account.blade.php`
- Modify: `BookingController::store`, `HomeController` (`data.member`: first name or null; page sent `no-store, private` for a member), `sheet.blade.php`, `sheet.js`, `header.blade.php`, `routes/web.php`
- Test: `tests/Feature/Members/{AccountPageTest,MemberBookingTest}.php`

**Interfaces:**
- Consumes: `CurrentMember::get()`, `Balance::of()`, `CancelBooking`, `Booking::url()`, `Bill::invoiceUrl()`.
- Produces: `GET /account` — upcoming bookings (view, cancel), the last 50 paid bills with their links, and "You owe ₹…" when the balance is above zero, "The club owes you ₹…" when below.
- For a signed-in member, `POST /api/bookings` takes the number and name from the membership and ignores any in the request. If the sheet was opened as a member but the login has ended, it answers `signed_out` and the sheet asks for a number.

- [ ] **Step 1: Write the failing tests** — books with no details typed; a number in the request is ignored; same limits as a guest; `signed_out`; the account shows only this member's and this club's bookings and bills; cancelled bills are left out; cancel works, and is refused while today is paused; signed out goes to login and back.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite; `npm run build`.
- [ ] **Step 5:** Commit "Members: book without typing, and see their account".

### Task 6: Booking messages

**Files:**
- Create: `database/migrations/2026_12_27_000004_create_messages_table.php`, `app/Models/Message.php`, `app/WhatsApp/{DueMessage,SendBookingMessage}.php`, `app/Console/Commands/SendMessagesCommand.php` (`messages:send`)
- Modify: `routes/console.php` (every minute, `withoutOverlapping`, website only), `BookingController::store`
- Test: `tests/Feature/WhatsApp/{DueMessageTest,SendMessagesTest}.php`

**Interfaces:**
- Produces: `messages`: ULID id, `booking_id` nullable, `kind` (`booked|reminder|changed|cancelled|test`), `station_id`, `starts_at` (what it told them), `status` (`sending|retry|sent|delivered|read|failed|skipped`), `wa_id`, `reason`, `sent_at`, timestamps.
- Produces: `clubs.wa_{booked,reminder,changed,cancelled}_since` nullable timestamps: null is off, and a switch covers bookings created from then on. `customers.messages_stopped_at`, `customers.whatsapp_user_id`. None of these leave the website.
- Produces: `DueMessage::for(Booking $booking, CarbonInterface $now): ?string` — the kind that is due, by these rules, in order:
  1. Nothing if the start has passed, the customer has no number, has stopped messages, or `whatsapp` is off.
  2. `cancelled` if staff cancelled it (`cancelled_by` set), something was told before, and `cancelled` wasn't.
  3. Nothing unless the booking is still `booked`.
  4. `booked` if nothing was told yet.
  5. `changed` if the table or start differs from what was last told, and the booking has been still for 60 seconds.
  6. `reminder` from 2 hours to 1 hour before, if created at least 3 hours before the start, none was sent for this start, and nothing else was told in the last hour.
- A kind that is switched off is recorded as `skipped`, so later changes are still compared with the right details.
- Produces: `SendBookingMessage::handle(Booking $booking, CarbonInterface $now): void` — claims the message under a lock on the booking, sends outside the lock, writes the result. Text is made at sending time, so a retry carries the latest details. `Retry` failures go again each minute until 15 minutes old. `Unknown`, or a claim older than 5 minutes, becomes `failed` with "No answer from WhatsApp. It may have arrived." and is never sent again.
- "Hi {name}": a member's own name, else the typed name if it is only letters, spaces, dots, hyphens and apostrophes and at most 25 characters, else "Hi there".
- The command stops after 45 seconds and carries on next minute.

- [ ] **Step 1: Write the failing tests** — each rule above, at its edge; a PC move and an offline booking arriving by sync are told; three moves in a minute give one message; moved away and back gives none; customer's own cancel gives none; two runs at once send once; each failure kind; a retry after a move carries the new table and time; a link or an advert as a name gives "Hi there"; switches affect only later bookings; not set up sends nothing; the online booking's answer doesn't wait for WhatsApp.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite.
- [ ] **Step 5:** Commit "WhatsApp: booking messages and reminders".

### Task 7: Deliveries, replies, STOP

**Files:**
- Create: `app/Http/Controllers/WhatsAppWebhookController.php`, `app/WhatsApp/{TakeStatus,TakeReply}.php`
- Modify: `routes/api.php` (`GET|POST /api/whatsapp`, `mode:cloud`)
- Test: `tests/Feature/WhatsApp/WebhookTest.php`

**Interfaces:**
- `GET` answers Meta's challenge when the verify token matches, else 403. `POST` needs `X-Hub-Signature-256` over the raw body, compared with `hash_equals`, else 403; then always 200, so Meta doesn't repeat it.
- Statuses match by our reference first, then `wa_id`, and only move forward: sent, delivered, read. `failed` never replaces delivered or read. An `Unknown` failure becomes delivered if the report says so. The person's WhatsApp user id is kept on the customer.
- Replies: found by number, else by WhatsApp user id. `STOP` and `START` (any case, spaces trimmed) set and clear `messages_stopped_at`, each answered once: "You won't get booking messages any more. Reply START to get them again." and "You'll get booking messages again." Anything else gets the automatic answer once a day per person. Reports for another phone id, older than a day, or seen before are ignored.

- [ ] **Step 1: Write the failing tests** — each line above; an unsigned or altered report changes nothing; STOP from someone whose number is hidden; STOP from an unknown number is answered and harmless; malformed JSON answers 200 without an error.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite.
- [ ] **Step 5:** Commit "WhatsApp: deliveries, replies and STOP".

### Task 8: The owner's Messages page

**Files:**
- Create: `app/Filament/Pages/Messages.php`, its view
- Modify: `BookingResource` (messages on the booking's page; the cancel box says whether the customer will be told), `ViewCustomer` ("Messages stopped"), counter wording that says customers aren't told
- Test: `tests/Feature/Admin/MessagesPageTest.php`

**Interfaces:**
- Consumes: `WhatsApp::ready()`, the `clubs.wa_*_since` columns, `Message`.
- Saving a switch that was already on keeps its time. Without the settings, the switches are disabled and the page says "WhatsApp isn't set up yet." **Send a test message** sends `booking_confirmed` with sample details, at most 10 an hour.

- [ ] **Step 1: Write the failing tests** — owner only; switching on sets the time, saving again keeps it, off clears it; test message sent, and a failure shown in plain words; this month's counts by kind; the last 20 failures; no secret on the page; booking page lists its messages and their state.
- [ ] **Steps 2–4:** FAIL, implement, PASS; whole suite.
- [ ] **Step 5:** Commit "Owner pages: WhatsApp messages".

### Task 9: Privacy, clean-up, guide and browser check

**Files:**
- Create: `docs/whatsapp-setup.md`, `app/Console/Commands/PruneMessagesCommand.php` (`messages:prune`, daily), `tests/Browser/member-flow.mjs`
- Modify: `site/privacy.blade.php`, `README.md`, `tests/Browser/booking-flow.mjs`
- Test: `tests/Feature/WhatsApp/PruneMessagesTest.php`, `tests/Feature/Site/PrivacyPageTest.php`

- [ ] **Step 1: Write the failing tests** — login codes go after 1 day, expired member logins at once, messages after 90 days, and nothing newer; the 12-month clean-up ends a membership; the privacy page names WhatsApp and Meta, STOP, the member cookie and both periods, and no longer says "never share".
- [ ] **Steps 2–4:** FAIL, implement, PASS.
- [ ] **Step 5: Write `docs/whatsapp-setup.md`** — for the client: the Meta account, number and card; the five templates exactly as they must be typed in, with kind (authentication or utility), sample values and buttons; the webhook address and fields; which `.env` lines to fill; how to test. Every template there must match `Template` value for value.
- [ ] **Step 6: Browser check** at phone size with a stand-in WhatsApp server: a guest books with a number only; staff make them a member; they sign in with the code, book without typing, see and cancel it in My account, sign out; no console errors; nothing wider than the screen at 360 px.
- [ ] **Step 7:** Whole suite on SQLite and MariaDB; commit "Members and WhatsApp: privacy, guide and browser check"; push; confirm the Windows build.
