# The Six Pocket: the counter on the club PC (local hub)

Status: draft for approval · 16 Dec 2026
Builds on: `2026-12-11-sixpocket-booking-design.md` (the main design) and the
booking-site and counter work already on the branch.
This is step 2 of the roadmap the user approved:
1. bookings on the counter (done)
2. **the local hub**
3. admin panel
4. customers and credit
5. printers and kitchen
6. lights and TVs
7. online payments and WhatsApp
8. go live, then the second club

## 1. What this is for

The counter screen runs from the website today, so it stops working the moment the
club's internet drops. In a club, an outage in the middle of the evening means no
billing, no starting tables and no record of who played.

This step moves the counter onto the club's own Windows PC. The counter works with
or without the internet. It sends everything to the website as soon as it can, and
picks up new online bookings within seconds.

The hub also lays the ground for steps 5 and 6. Bills and kitchen slips must print,
and lights and TVs must switch, even when the internet is down. All of that runs on
the club PC.

**What success looks like:**
- An evening with the router unplugged runs normally at the counter.
- Every bill made during the outage reaches the website once the router is back.
  None is lost and no invoice number is used twice.
- The website never sells today's tables while it can't see the club floor.

## 2. Decisions made with the user

- **Outage rule:** "Stop today only". While the website can't hear from the club
  PC, it stops taking online bookings for today. Later days stay open.
- **The PC:** the client already owns a Windows PC for the counter.
- **How the hub runs:** option 1, which the user called a "native desktop
  application". It is read here as an app installed on the PC, with its own icon
  and its own full-screen window, not a web page in a browser. Section 5 gives the
  approach. **This reading needs the user's confirmation.**
- **Earlier decisions that still hold:** Laravel, prices include GST, one bill for
  table time and café, café orders and stock later.

## 3. Goals, non-goals, anti-goals

### Goals
- The counter keeps working during an internet outage. Every counter feature
  built so far works offline:
  - walk-ins and check-ins
  - billing and payment
  - café items
  - blocks
  - moves
  - today's bookings list
- Floor records reach the website within a few seconds while online. Floor
  records are sessions, bills, payments, blocks and the activity log.
- New online bookings and customer cancellations reach the counter within about
  5 seconds while online.
- The website pauses today's online bookings when it can't see the floor, and
  resumes by itself once the PC has caught up.
- **Installing:** one Windows installer. After that the app updates itself.
- Each club with a PC pairs it with the website. The second club works the same
  way.

### Non-goals (this step)
- **A second counter device in the club,** such as a staff phone or a café tablet.
  Only the club PC runs the counter. A one-line note says how it could be added
  later.
- Printing, kitchen slips and relays. They come in steps 5 and 6, built on this hub.
- The owner's remote view of the floor. It comes with the admin panel in step 3,
  which reads the data the hub sends.
- Customer rescheduling, which comes in step 7.

### Anti-goals: failure even if it "works"
- **Staff waiting on the internet** for anything that happens on the floor: start,
  stop, bill, pay, check in, move, block.
- **A lost bill,** or a duplicate invoice number.
- **The website quietly selling a table that's in use,** beyond the few-second
  window described in section 9.
- **A sync that stops silently.** If sync stops, the counter says so on screen.
- **A setup only a developer can repair on site.** The PC must recover from power
  cuts and restarts on its own.

## 4. Constraints

- **Hosting:** Hostinger web hosting runs the website. PHP and MySQL only, no SSH
  daemon of our own, no database replication, no inbound connections to the club.
  The hub only makes outbound HTTPS requests to the website.
- **The PC:** Windows, which the client already owns. Its clock and its power are
  only as reliable as the club's. The main design already assumes a UPS.
- **No Windows machine here.** Development and tests run on Linux. Windows
  behaviour is checked on GitHub's Windows machines (section 13) and once on the
  club PC itself.
- **Nothing is live yet.** Database tables can still change shape without moving
  real data.
- **The repository is public,** so the installer must not contain any secret.

## 5. Approaches

These were considered in conversation:

| Approach | Verdict |
|---|---|
| Copy the database directly between the website and the PC (replication) | Ruled out: Hostinger web hosting doesn't allow it |
| Make the counter work offline inside the browser | Ruled out: it means rewriting the counter that was just built |
| **Same Laravel app on the PC with its own database, syncing over HTTPS** | Chosen. Each counter action stays written once |

**How the PC runs it.** The user picked option 1 and called it a "native desktop
application". The ways this can be built:

1. **A NativePHP desktop app (chosen).** NativePHP packages a Laravel app with its
   own PHP inside a desktop shell and produces a normal Windows installer. Version
   2.6 supports Laravel 13. Checked in its source, it provides:
   - full-screen ("kiosk") windows that staff can't close
   - opening at Windows sign-in
   - background PHP processes that restart if they crash
   - a built-in scheduler that runs every minute
   - a SQLite database in the PC's app-data folder, migrated on every new version
   - printing to a named printer, which step 5 needs for the bill printer and the
     kitchen printer
   - self-updates from GitHub Releases

   **Trade-offs:**
   - It only runs while a Windows user is signed in and the app is open. The PC is
     therefore set to sign in automatically, and the app opens at sign-in.
   - The app's web server only listens on the PC itself, so no second device can
     use it. Section 3 already rules that out.
   - The installer is about 150 to 200 MB.
2. **Windows services plus Edge in kiosk mode** (the original option 1).
   - It starts before anyone signs in and other devices can reach it.
   - **Trade-offs:** install scripts can't be tested here, updates are by script,
     and printing to two different printers needs a separate printing setup.
3. **WSL2 or Docker Desktop.** Ruled out earlier: fragile after power cuts and
   Windows updates.

NativePHP matches the user's words. It also gives the two things that matter most
when the developer isn't on site: self-updating, and printing to named printers.

## 6. What people see

### Staff at the counter (club PC)
- **First run.** A setup screen asks for the website address (already filled with
  `https://www.sixpocket.in`) and a **pairing code**. The owner gets the code from
  the website (section 11).
  - The screen then shows "Connecting… downloading tables, prices, staff logins and
    bookings".
  - After that, the normal sign-in page appears. Staff sign in with their usual
    logins, which now work offline too.
- **Normal day.** The counter is the one built in step 1, full-screen. A small dot
  in the top bar shows "Online".
- **Internet drops.** After 15 seconds without contact, a banner shows:

  > ⚠ No internet since 7:42 PM. The counter works as normal. Online bookings made
  > after 7:42 PM aren't shown, and the website has stopped taking bookings for
  > today.

  While offline:
  - **Phone bookings** can only be for today. Later days in the phone sheet are
    greyed out with "Later days need the internet".
  - **Blocks** can't reach past today's closing time.
- **Internet back.** The PC sends everything first, then fetches. The banner goes
  away and a toast says, for example, "Back online. 2 new online bookings."
- **Clash after reconnect.** Within the few-second window (section 9), a walk-in or
  phone booking can collide with an online booking made at the same moment. The
  affected card or booking shows a flag such as "Double-booked with SP-4821". It
  offers the existing **Move to another table** action.
- **Clock wrong.** If the PC's clock is more than 2 minutes off the website's
  clock, the counter shows: "This PC's clock is 7 minutes slow. Bills use this
  clock. Fix the time in Windows settings."
- **Sync problem.** If the website refuses something the PC sends (section 8.4),
  the counter shows "Sync stopped: <reason>. The counter still works. Call the
  developer." It keeps working offline-style.
- **PC replaced.** If the owner pairs another PC, this one shows "This PC is no
  longer the club's counter" and stops (section 11).
- **Closing the app** is owner-only, from a menu that asks for the owner's
  sign-in. Staff can't close or minimise the window.

### Customers (website)
- **While the club PC is in contact,** nothing changes.
- **When the club is open and the website hasn't heard from the PC for a minute:**
  - **Booking:** the Today chip says "Today · call to book" and shows **Call** and
    **WhatsApp** buttons. Tomorrow and the day after book as normal.
  - **A customer who had the page open** and tries to book today gets: "We can't
    take online bookings for today right now. Call or WhatsApp the club."
  - **Manage page:** cancelling one of today's bookings shows "Call the club to
    cancel today's booking." Later bookings cancel as normal.
  - **Homepage live map:** it shows "Live view paused". Tables are drawn neutral,
    with no lights and no player, and the cards say "Call to check". The Book bar
    still works for later days.
- **Before opening time,** today's bookings stay open even if the PC is off
  (section 9).

### Owner (until the admin panel)
- **Commands on the website server** (Hostinger SSH or the terminal):
  - `php artisan sixpocket:hub-pair <club>` gives a pairing code, valid for 15
    minutes.
  - `php artisan sixpocket:hub-status` shows the PC's last contact, its version and
    how much it still has to send.
- **Website counter for a club with a PC:** `/counter` on the website shows "The
  counter for The Six Pocket runs on the club PC." The admin panel (step 3) will
  add the live floor and the pairing button.

## 7. How it fits together

One codebase, two modes, set by `SIXPOCKET_MODE`:

| | `cloud` (Hostinger) | `hub` (club PC app) |
|---|---|---|
| Database | MySQL | SQLite in the PC's app-data folder |
| Public site, booking API | on | off |
| Counter | only for clubs **without** a PC | on |
| Hub API (`/api/hub/*`) | on | off |
| Sync process | — | always running |
| Links on bills and bookings shared with customers | website address | **website address**, not the PC's |

- **Clubs without a PC** keep working exactly as now, with the counter on the
  website. Pairing a PC switches that club's counter to the PC.
- **Unpairing:**
  - Removing the PC switches the club's counter back to the website.
  - From then on, the website issues invoice numbers, starting after the last
    number the PC sent.
- **Customer links:** invoice and booking links always point at the website. A
  link shared from the PC works once that bill or booking has synced, which takes
  seconds.

## 8. Data: who owns what, and how it moves

### 8.1 Ownership

| Data | Written by | Moves |
|---|---|---|
| Club details, GST details, stations, rates, tax categories, menu, opening hours, special days | website | down to the PC |
| Staff logins (users, club roles, password hashes) | website | down. "Keep me signed in" tokens stay on each device |
| Customers | both, keyed by phone number | travel inside bookings, by phone, never by id |
| Bookings: creating them | the website: online bookings, and phone bookings while the PC is online. The PC: phone bookings while offline, today only | both ways |
| Bookings: check-in, no-show, staff cancel, move | PC | up |
| Bookings: customer cancel | website | down |
| Play sessions, segments, bills, bill lines, payments, blocks, activity log | PC (website for clubs without a PC) | up |
| Invoice counters | PC (website for clubs without a PC) | up. The PC takes over the website's value when it is paired |

**Hub-only records are always pushed.** The website never edits a play session,
segment, bill, bill line, payment, block or activity entry that came from a PC.

### 8.2 IDs that can't clash

Two databases, and later two clubs' PCs, create rows in the same tables. So every
table that more than one place creates rows in uses **ULID primary keys**:
- bookings
- play_sessions
- session_segments
- bills
- bill_lines
- payments
- station_blocks
- activity_log

For those tables, the same id is used everywhere. Syncing a row means sending it
as it is.

Tables only the website creates keep their integer ids, and the PC stores the same
numbers: clubs, users, club_user, tax_categories, stations, rates, menu tables,
opening_hours and special_days.

- **Customers keep local integer ids.** In sync they are referred to by phone
  number, and the receiving side finds or creates the customer by phone.
- **No-show count:** the counter shows how many no-shows a customer has. Only the
  website has the full history, so a customer row sent to the PC carries that
  count with it.
- **Invoice counters** are matched by (club, financial year).

*My call:* nothing has been deployed, so the existing migrations are changed in
place rather than adding conversion migrations. Local demo databases are rebuilt
with `migrate:fresh --seed`.

### 8.3 Push: the PC sends what changed

- **The outbox.**
  - Every change the PC makes to a row it sends up adds an entry to a local
    `sync_outbox`, in the same database transaction as the change.
  - Each entry holds the table, the row id and a snapshot of the whole row.
  - A deleted row is sent as a deletion. The counter deletes rows in two places:
    a discarded empty café bill, and a removed bill line.
  - Recording happens in one place (model events on the synced models), not in
    each counter action.
- **Sending.**
  - The sync process sends the outbox oldest first, in batches. It sends straight
    away when there's something to send, and otherwise checks in every 5 seconds.
  - The website applies a batch in one transaction and replies with the last entry
    it applied. The PC then removes those entries.
- **Safe to resend.** Applying the same snapshot twice changes nothing, so a
  repeated or partly failed send is harmless.
- **What the website checks** on every row:
  - it belongs to the PC's own club
  - its station, user and booking belong to that club

### 8.4 What the website does with a row it can't accept

The website accepts every row the PC owns. There is one change it may make on
arrival:
- **The case:** a booking made offline whose code (SP-XXXX) is already taken.
- **What happens:** the website gives it a new code and sends that back. The PC
  updates the booking and shows staff the new code.

Any other refusal is a bug or tampering. Sync then stops at that entry so nothing
is applied out of order. The counter shows "Sync stopped…" (section 6) and keeps
working. The error is logged on both sides with the entry, for the developer.

### 8.5 Pull: the PC fetches what changed on the website

- **The change log.**
  - The website keeps a per-club log of changes the PC needs: bookings created or
    cancelled on the website, and edits to the reference data in 8.1.
  - Changes that came from the PC itself aren't echoed back to it.
- **Fetching.**
  - Each check-in asks for changes after the PC's cursor.
  - The website answers with the **current state** of each changed row, so applying
    it is always safe.
  - Each fetch re-reads a small overlap behind the cursor, so a change that
    committed late is never missed.
- **Full refresh.** Every 10 minutes, and at startup, the PC re-fetches all
  reference data and all bookings in its window, and replaces what it holds. This
  is a safety net.
- **What the PC keeps:**
  - all reference data
  - bookings from the previous business day up to the staff booking window (30
    days ahead), so the phone booking sheet shows real availability
  - the customers those bookings belong to
  - its own floor records, which it deletes once they're both sent and older than
    90 days (*my call*; the website keeps everything)
- **Cleaning up on the PC:**
  - Local cleanup never removes a row that a kept row still points to, such as a
    booking that a kept session belongs to.
  - A row the website deleted is deleted on the PC too, through the change log or
    the full refresh.

### 8.6 Check-in, caught up, and the clock

- **One request does everything:**
  - `POST /api/hub/sync` sends the outbox batch, the cursor, how much is still
    waiting to send, the app version and the PC's clock.
  - It returns what was applied, the changes, the new cursor and the website's
    time.
- **The website's record of the PC:**
  - **last contact:** set on every check-in
  - **caught up at:** set only when the PC reported nothing left to send
- **Order after an outage:** the PC sends everything, then fetches. So the website
  only marks the PC caught up after every walk-in from the outage has arrived.
- **The clock:** the PC compares its clock with the website's time on each
  check-in, which drives the clock warning in section 6.

## 9. Rules while online and offline

- **When the website pauses today:**
  - the club has a paired PC, **and**
  - the time is between today's opening and closing time, **and**
  - the PC hasn't been caught up for **60 seconds**.

  It resumes on the first check-in that is caught up.
- **Before opening time, today stays open even if the PC is off** (*my call*). Many
  clubs switch the counter PC off at night, and no table can be playing before
  opening.
  - **The rare case:** the PC is on but offline before opening, and staff start a
    table early.
  - **What happens:** that walk-in is flagged as a clash when the PC reconnects.
  - **On a PC that runs 24/7,** this rule changes nothing.
- **When the counter calls itself offline:** after 15 seconds (3 missed
  check-ins) it shows the banner. It never waits for the internet for any floor
  action.
- **Phone bookings at the counter:**
  - **Online:** the counter sends the booking to the website and waits for the
    answer, about a second. The website decides, with its row locks, like any
    booking. The PC then stores the result.
  - **The same booking, never two:** the PC picks the booking's id, code and link
    token itself and sends them with the request. If the answer is lost and the
    counter then saves the booking offline, it is still the same booking.
  - **No answer within 5 seconds** counts as "can't be reached".
  - **The website can't be reached:**
    - For today, the counter saves the booking on the PC, marked "made offline".
    - For a later day it says "No internet. Bookings for later days need the
      internet. Note the caller's number and book them when it's back."
- **No-shows are released on the PC** for clubs with a PC, because check-ins happen
  there. The website's scheduled release (`bookings:mark-no-shows`) skips those
  clubs. During an outage this doesn't matter, because today is paused.
- **Blocks while offline** end at today's closing time at the latest, so the
  website never sells a later slot on a table the PC blocked offline.
- **The accepted gap.** In the first minute of an outage, and in the few seconds
  of normal sync delay, the website may sell a slot the counter has just used. A
  walk-in can't be stopped, so the design flags the clash on the counter rather
  than blocking staff. The existing booking-clash and overrun warnings already
  cover the in-use case, and a new flag covers two overlapping bookings on one
  table.

## 10. When both sides changed the same booking

Bookings are the only rows both sides write after creation. Both sides merge with
the same rule, so they always end up agreeing:

- **Status:** the higher status wins:

  `booked` < `no_show` < `cancelled` < `checked_in` < `completed`

  - **A check-in beats a customer's cancel.** They are at the club, and the
    override is logged.
  - **A customer's cancel beats a no-show.** Customers can only cancel before the
    start time, and no-shows happen after it. So a cancel arriving late is a sync
    delay, and the customer shouldn't get a no-show mark for it.
  - **No status ever goes back down,** except through this rule.
- **Table and times** (station, start, end) after creation: the PC's version
  always wins, because only the counter moves bookings until step 7.
- **Everything else is set when the booking is created,** and never changes.

## 11. Pairing and replacing the PC

- **Pairing:**
  1. `sixpocket:hub-pair <club>` gives a one-time code, valid for 15 minutes.
  2. The PC sends the code and gets a **hub token**.
     - The website keeps only a hash of the token.
     - The PC stores it encrypted with Windows' own data protection (NativePHP's
       `System::encrypt`).
  3. The PC downloads everything (8.5) and takes over invoice numbering from the
     website's current value.
- **When pairing is refused:** while the website counter has a running table or
  an open bill for that club. The message is "Close all running tables and bills
  on the website counter first."
- **One PC per club.**
  - Pairing a new PC cuts the old one off completely. Its requests are refused,
    and it shows "This PC is no longer the club's counter".
  - If the old PC last reported unsent changes, or was in contact in the last 10
    minutes, the command warns first: "The old PC still has N changes to send.
    Pairing now loses them." It goes ahead only with `--force`.
- **Unpairing** (`sixpocket:hub-unpair <club>`) gives the same warning, then moves
  the counter back to the website.

## 12. The desktop app

- **Window:** one full-screen kiosk window on the counter screen, showing the
  sign-in page or `/counter`. Staff can't close it.
- **Starting up:** the app opens at Windows sign-in.
  - The counter is usable straight away, even with no internet at boot.
  - The sync process starts alongside it.
- **Background:**
  - The sync process is a persistent NativePHP child process
    (`artisan sixpocket:sync --loop`), restarted if it crashes.
  - NativePHP's scheduler runs `bookings:mark-no-shows` and the local cleanup.
- **Outside links:** links to other sites (WhatsApp, Google Maps) open in the PC's
  browser, not inside the counter window.
- **Database:**
  - NativePHP's SQLite database in the app-data folder, in WAL mode.
  - Transactions start as `IMMEDIATE`, so counter actions and the sync process,
    the two writers, never read stale data and then write over each other.
- **Secrets:** none in the installer.
  - The app key is created on the PC at first run.
  - The hub token is stored encrypted (section 11).
- **Updates:**
  - A version tag on GitHub builds a new installer and publishes it as a GitHub
    Release. The repository is public, so no download token is needed.
  - The app downloads updates in the background and installs them when it next
    restarts. Database changes run on the new version's first start.
  - **Order:** the website is always updated first, and it accepts the previous
    desktop version's sync format. A PC that's too old gets "Update needed" and
    keeps working offline until it has updated.
- **Signing:** the installer is unsigned at first. Windows shows "Windows protected
  your PC" once; click **More info → Run anyway**. Signing can be added later; it
  costs money.
- **Club PC setup** (a checklist in the docs, done once):
  - a Windows user account for the counter that signs in automatically
  - sleep set to Never
  - Windows Update active hours set to the club's opening hours
  - the UPS connected
  - the installer run
  - the PC paired

## 13. How it gets tested

- **Sync logic:** the sync code is plain classes that take a database connection.
  Feature tests can then run a website side and a PC side in one test, each with
  its own database. They cover:
  - push
  - pull
  - the merge rules
  - offline booking codes that clash
  - pairing, replacing and unpairing
  - the today pause and the opening-hours rule
  - a refused row stopping sync
- **End to end:** two real servers, the website on one port and a hub-mode app on
  another with its own SQLite file, driven by a browser script.
  - The script pairs the PC, starts a walk-in and sees it on the website map.
  - It then cuts the PC off by pointing it at a dead address. It checks that the
    counter shows the banner, and that the website pauses today after a minute.
  - Finally it reconnects and checks that everything arrives and today reopens.
- **MariaDB:** the existing locking test keeps running on MariaDB, since Hostinger
  runs MySQL.
- **Windows:** a GitHub Actions workflow on GitHub's Windows machines runs the
  test suite and builds the installer on every push. On a version tag it
  publishes the release. The installer is downloadable from the workflow run.
- **On the club PC, once:** the user installs, pairs and goes through a short
  checklist: start a walk-in, unplug the router, try booking today on a phone,
  plug the router back in.

## 14. Security

- **The hub API:**
  - HTTPS only.
  - The bearer hub token is checked against its hash and the club's current PC.
  - Requests are rate-limited.
  - Every pushed row is checked against the PC's club (8.3).
- **What the PC holds:**
  - It downloads staff password hashes, as needed for offline sign-in.
  - Customer phone numbers only for bookings in its window.
  - Never the website's other data, such as booking IP addresses or other clubs.
- **Logins switched off while offline:** a login switched off on the website still
  works on the PC until it reconnects. The existing check then signs that person
  out on their next page.
- **The PC's web server** listens only on the PC itself.

## 15. Left to the builder

- Batch sizes, retry backoff, the overlap size on pull, and the exact shape of the
  JSON.
- How model events feed the outbox, and which fields each table sends. Leave out
  booking IP addresses and remember-me tokens.
- How the counter's chime works with ULIDs. It must still play once per new online
  booking.
- How the app key is created at first run within NativePHP.
- Where the hub status shows in the counter's top bar.
- The test harness that runs both sides in one test process.

## 16. Before this goes to the club

- **The user:** confirm the reading of "native desktop application" (section 5).
- **The client:**
  - Set up the PC as in section 12: automatic sign-in, sleep Never, UPS.
  - Run the installer once and pair the PC.
- **Still open from earlier:**
  - The early-leaving charge: is booked time the minimum?
  - The 3D model licences.
  - The GST details from the accountant.
  - The real opening hours.
  - The privacy text review.
  - The payment gateway and WhatsApp Business paperwork.
