# The Six Pocket

This is the booking website, counter screen and owner pages for The Six Pocket snooker and pool club, at www.sixpocket.in. It's built with Laravel 13 and MySQL, and runs on Hostinger web hosting.

- **The design**: `docs/superpowers/specs/2026-12-11-sixpocket-booking-design.md`
- **The owner pages' design**: `docs/superpowers/specs/2026-12-17-admin-panel-design.md`
- **The approved phone prototype**: `docs/design/prototype/sixpocket-mobile.html`. Open it in a browser.

## What's built so far

**The booking site** at `/`, for customers on their phones:

- A live 3D map of the club. Tables in use are lit, with a player at the table; free ones are dark. It refreshes every 20 seconds while it's on screen.
- **Book** in three steps, with no account: the game (and 1 or 2 players on a PS5), a table or "Any", today or the next 2 days, a start time, a length, then a mobile number (the name is optional). Only free times are shown.
- No double bookings: two people pressing Book for the same time get one booking, and the second is told "Someone just booked that time."
- One number can hold 2 upcoming online bookings. A table is held for 15 minutes after the start time; after that the booking is marked a no-show.
- **The booking page** at `/b/{code}?k=…`: the booking, directions, add to calendar, share on WhatsApp, and cancel until the start time.
- **Members** are added by the club, at the counter or in the owner pages. At `/member/login` they sign in with a 6-digit code sent by SMS, then book without typing anything. `/account` shows their bookings, past bills and what they owe. A member is **Member** or **Exclusive**; for now Exclusive is only a badge, until the client names its benefits.
- **WhatsApp messages**, if the owner switches them on: booked, a reminder 2 hours before, changed and cancelled. Replying STOP ends them. See [WhatsApp](#whatsapp) below.
- `/menu` (the café menu) and `/privacy` (the privacy notice).
- It works without JavaScript too, showing Call and WhatsApp instead of the map.

**Sign-in** for staff and the owner:

- **`/login`**: staff and the owner sign in with a mobile number or an email.
  - The owner lands on `/admin` and staff land on `/counter`.
  - After 5 wrong passwords, that number or email is locked for a minute.
  - "Keep me signed in on this device" is ticked by default, so the counter device stays signed in.
  - A switched-off login is signed out the next time it opens a page.
- **`/forgot-password`**: sends a reset link to a login's email. Staff who sign in with a mobile number ask the owner instead.

**The counter screen** at `/counter`, for walk-ins, café and billing:

- All 6 tables and consoles on one screen, refreshed every 5 seconds. A table in play glows, with a ticking timer and its running charge.
- **Start** a table: the booking code if one is due (staff can skip it, and each skip is logged), then **Members match** or **Non-members match**. A members match picks the players: 2 for singles, 4 for two teams, 1 or 2 on a PS5. At least one is a member; the rest can be guests. Non-members start at once.
- **More**: change the expected end, switch a PS5 between 1 and 2 players, or move the group to another free table. Each part is charged at its own rate.
- **Block** a table for a repair or a private event, until a time or until it's unblocked.
- **Stop & bill**: time is charged per minute with a 30-minute minimum, and café items go on the same bill. A café bill can also be opened on its own.
- **Who pays?** opens after a members match stops. One player takes the whole bill, or it's split equally between those ticked, each with their own bill and number. Members' shares go on their accounts; a guest pays at once by cash, UPI or card. A café item can be given to one player. A split can be undone until the first share is paid or put on an account. A non-members bill carries the name of whoever booked.
- **Payment**: a discount with a reason, then cash, UPI or card, or a split between two. An optional buyer GSTIN gives a business GST bill.
- Every paid bill is a **GST tax invoice** with the next number in the financial year (`SP1/2627/000001`). Every action is logged with who did it.

**Bookings on the counter:**

- A table turns amber and shows **Check in** from 30 minutes before a booking until 15 minutes after its start. One tap starts the timer at the booked rate; the group pays at least the booked time.
- **Bookings** in the top bar lists today's bookings. From a booking: check in, mark a no-show (after the start time), move it to another free table of the same game, or cancel it with a reason. A number with 2 or more no-shows is flagged.
- A new online booking plays a short chime and shows who booked what. The sound starts working after the first tap on the screen.
- **Clash warning:** starting a walk-in that would run into a booking (until its expected end, or for the next hour when it's open-ended) offers "Move {name}'s booking to {table}", "Start until {time}" or "Start anyway".
- **Phone bookings** for callers, from the Bookings list or the phone button on a free table: up to 30 days ahead, and the 2-booking limit doesn't apply.

**Customers and credit:**

- **Mobile numbers** are optional on a walk-in and can be added to any open bill. A number shows the customer's name, visits, what they owe and no-shows. The same number typed with `0`, `+91` or spaces is one customer.
- **Every member has an account.** "Put on {name}'s account" is a way to pay, alone or as half of a split. One limit covers every member: **Booking rules** in the owner pages, ₹2,000 to start with. Over the limit, they pay at once. The invoice shows what went on the account, never the total owed.
- **Customers** in the counter's top bar searches by name or number and takes a payment in cash, UPI or card. Cash counts in the drawer. A repayment can be undone for 10 minutes by whoever took it, until the cash is counted.
- **Owner pages:** a customers list with what each owes, and on each customer: make them a member, choose their type, record money paid to the owner, write off with a reason, record a refund, or delete their details (not while money is owed). **Home** shows what the club is owed; **Takings** shows credit given, collected and written off. Repayments are not takings: the bill already was.
- All of it works on the club PC without internet, and syncs when it's back.
- Customer details are removed 12 months after the last visit, unless money is owed.

After updating an existing copy, run `php artisan migrate`.

**The customer's invoice** at `/i/{link}`: a receipt page that prints on an 80 mm roll and can be shared on WhatsApp. It is only shown for paid bills and is kept out of search engines.

**The club PC**: the counter as a Windows desktop app that keeps working without internet. See [Club PC](#club-pc) below.

- The PC keeps its own copy of the tables, prices, staff logins and bookings, and syncs with the website every 5 seconds.
- **Offline**, the counter carries on: walk-ins, café, bills and payment, and phone bookings for today. A banner says since when there's been no internet. When it's back, everything is sent and "Back online." shows.
- **The website pauses today's online bookings** when it hasn't heard from the PC for a minute while the club is open: Today shows "Call to book", and the map says "Live view paused". Later days stay bookable.
- Once a club has a PC, the website's `/counter` becomes **Tables**: staff and the owner can start and stop tables, change bills and take payment there. Each action is sent to the PC, which does it and answers, usually in 1 to 2 seconds. If the PC is away, the page says to do it at the counter. Printing, kitchen slips, the cash count, bookings and moving or blocking a table stay at the counter. Cash taken on the website counts in the club's drawer, and the cash count shows who took it.

**Cash and cancelled bills on the counter:**

- **Cash** in the top bar shows what should be in the drawer since the last count.
  - **Pay out cash** records cash taken from the drawer (milk, a gas cylinder) with what it was for. It can be undone for 10 minutes by whoever recorded it.
  - **Count the cash** records what was counted and what was left in the drawer, and says whether it's short or over.
- **Cancel bill** on a paid bill, for the owner's login only, with a reason. The bill keeps its number, drops out of takings and shows "Cancelled" on the customer's invoice. Money given back is recorded with Pay out cash. The owner finds today's paid bills under **Bills**.

**The owner pages** at `/admin`, for the owner only (staff get "You don’t have access to the owner pages."). On the club PC they don't exist.

- **Home:** today's takings so far, every table now, the rest of today's bookings, open bills, today's expenses, the last cash count and when the club PC last sent its records. It refreshes every 30 seconds.
- **Money:**
  - **Takings** and the **GST report** for any dates, with CSV downloads for the accountant. Takings go by business day (a bill paid at 12:30 AM counts in the night before); the GST report goes by the date on each invoice, as GST returns do. Cancelled bills are listed but never counted.
  - **Expenses** (the owner's, with an optional receipt photo, and the counter's paid-outs, read only) and **Cash counts** (read only).
  - **Bills** and **Bookings**: search and open them. A booking can be cancelled with a reason, even while the club PC is offline; a check-in made on the PC first still wins.
  - When the club has a PC that hasn't sent its records in the last minute, these pages say since when.
- **Club:** tables (with a map preview), prices, opening hours and special days, booking rules, the café menu with photos, tax categories, and club and GST details with a checklist of what payment still needs.
- **Messages** (under Club): a switch for each WhatsApp message, a test message, this month's count and what failed.
- **People and devices:** staff logins (add, switch off, reset a password, sign out everywhere), the club PC (pairing code, status, disconnect) and the activity log.
- Anything in use is switched off or hidden, never deleted, so old bills and reports stay right. Every change is logged with who made it.

## Development copy on Windows

Double-click **Start dev copy.bat**. The first time, it downloads PHP, Composer and Node into `.dev-tools` (nothing is installed on the PC), sets up demo data and opens the counter. The first start needs internet and a few minutes; later ones take seconds. While it runs, a saved style shows at once and a changed screen reloads by itself. Ctrl+C in its window stops it.

To start again with fresh demo data (the old data file is kept beside it, renamed):

```bash
"Start dev copy.bat" -Reset
```

### Showing the whole system on one PC

Double-click **Start demo.bat**. It runs the website (port 8000) and the club PC's counter (port 8001) with its sync and lights, already paired, on demo data of its own (`database/demo-*.sqlite`). The steps for a demo with a real relay board are in [docs/demo-day.md](docs/demo-day.md). `"Start demo.bat" -Reset` starts with fresh data.

## Run it locally

You need PHP 8.3 or newer with the GD extension (with WebP, for café photos), Composer, and Node 20 or newer.

1. Install the PHP packages:

   ```bash
   composer install
   ```

2. Copy the example settings file:

   ```bash
   cp .env.example .env
   ```

3. Generate the app key:

   ```bash
   php artisan key:generate
   ```

4. Create the local database file:

   ```bash
   touch database/database.sqlite
   ```

5. Set up the tables and add the club:

   ```bash
   php artisan migrate --seed
   ```

6. Install the front-end packages:

   ```bash
   npm install
   ```

7. Build the front end:

   ```bash
   npm run build
   ```

8. Start the site:

   ```bash
   php artisan serve
   ```

Then open http://127.0.0.1:8000/login.

To try signing in, add the demo logins. This seeder refuses to run on the live site.

```bash
php artisan db:seed --class=DemoSeeder
```

The demo logins are:

- **Owner:** `owner@sixpocket.test`, or `98765 43210`
- **Staff:** `91234 56789`

Both use the password `sixpocket-demo`.

The demo also fills in placeholder GST details and a café menu, so you can try the counter:

1. Sign in as staff and open `/counter`.
2. Press **Start** on Snooker 1, then **Start Snooker 1**.
3. Press **⋯** on its card, then **Café items**, and add two Cold coffees.
4. Press **Stop & bill**, then **Stop the clock**.
5. Open **Discount**, choose **% off**, enter 10 and the reason "regular", and apply it.
6. Press **Cash**, or open **Split between two**.
7. Press **Print** to see the invoice.

Then sign in as the owner and open `/admin` to see the bill in **Takings**, **Bills** and the **GST report**.

## Tests

```bash
./vendor/bin/pest
```

The tests use SQLite. Hostinger runs MySQL or MariaDB, so before a release run them once on MariaDB as well. This also runs the test that two bookings at once really wait on each other's row locks; on SQLite that test is skipped. With a local MariaDB and an empty `sixpocket_test` database:

```bash
DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_DATABASE=sixpocket_test DB_USERNAME=your-user DB_PASSWORD=your-password ./vendor/bin/pest
```

### Browser check

This books two tables on the homepage at phone and desktop sizes, checks that the second person to book a time is turned away, and fails on any console error or a homepage over 250 KB. Start the site with `php artisan serve` first. Online bookings are limited to 10 tries an hour from one address, so clear the cache before running it again:

```bash
php artisan cache:clear
```

```bash
node tests/Browser/booking-flow.mjs http://127.0.0.1:8000
```

It uses Playwright with Chromium. Add a folder name at the end to save screenshots of each step.

A second check goes through the owner pages and the counter's cash sheet at phone size. It changes the Pool price to ₹200, so run it on a throwaway demo database. It opens Home, checks the new price on the homepage, opens Takings and the GST report, pays out ₹50 at the counter as staff, and checks that staff are refused at `/admin`:

```bash
node tests/Browser/admin-flow.mjs http://127.0.0.1:8000
```

A third check goes through credit at phone size: staff start a walk-in, add the demo member's number to the bill, put it on their account, take part of it back in cash, and the owner sees what is left. Run it on a freshly seeded demo database:

```bash
node tests/Browser/credit-flow.mjs http://127.0.0.1:8000
```

A fourth check goes through members, SMS and WhatsApp at 360 px wide, against a stand-in for both services that it starts itself on port 8767. Start the site on a freshly seeded demo database with these settings:

```bash
WHATSAPP_TOKEN=t WHATSAPP_PHONE_ID=1055 WHATSAPP_APP_SECRET=stand-in WHATSAPP_VERIFY_TOKEN=v WHATSAPP_API_URL=http://127.0.0.1:8767 SMS_API_KEY=k SMS_SENDER_ID=SIXPKT SMS_MESSAGE_ID=1 SMS_API_URL=http://127.0.0.1:8767 php artisan serve --no-reload
```

```bash
node tests/Browser/member-flow.mjs http://127.0.0.1:8000
```

A fifth check goes through the counter's 3D floor map: it taps every table, starts Pool 2 from the map, and checks the cards switch, the keyboard and the phone layout. Run it on a freshly seeded demo database:

```bash
node tests/Browser/floor-flow.mjs http://127.0.0.1:8000
```

## SMS

Members' login codes go through Fast2SMS, from the website only. `docs/sms-setup.md` has the setup steps for the client and the exact text to register. Until the three `SMS_` lines in `.env` are filled in, member login says it isn't available, and booking works as usual. `php artisan sms:test` sends a test to your own number.

## WhatsApp

Booking messages go through Meta's WhatsApp Cloud API, from the website only. `docs/whatsapp-setup.md` has the setup steps for the client and the exact message texts Meta has to approve. Until the four `WHATSAPP_` lines in `.env` are filled in, nothing is sent, and booking works as usual.

`php artisan messages:send` runs every minute from the scheduler and sends what is due. Never put real tokens in this repository.

## Club PC

The same code runs in two modes, set by `SIXPOCKET_MODE`:

- **`cloud`** (the default): the website on Hostinger, with MySQL.
- **`hub`**: the counter app on the club's Windows PC, with its own SQLite database. It has no public pages: `/` goes to the counter.

Setting up the PC at the club, step by step, is in [docs/club-pc-setup.md](docs/club-pc-setup.md). The design is `docs/superpowers/specs/2026-12-16-local-hub-design.md`.

### Pairing

A PC is paired with the website once, with a one-time code from the website's server:

```bash
php artisan sixpocket:hub-pair six-pocket
```

Type the code into the PC's **Connect this PC** page within 15 minutes. Pairing a new PC cuts the old one off; if the old one may still have changes to send, the command refuses unless you add `--force`. The website's own counter must have no table running and no bill open.

To check on the PC, or to cut it off so the website's counter takes over again:

```bash
php artisan sixpocket:hub-status six-pocket
```

```bash
php artisan sixpocket:hub-unpair six-pocket
```

### Running a PC next to the website on your machine

Use two SQLite files, one for each side. `--no-reload` matters: without it, `artisan serve` re-reads `.env` and drops the variables set on the command line.

1. The website, seeded with the demo data:

   ```bash
   touch /tmp/site.sqlite && SIXPOCKET_MODE=cloud DB_DATABASE=/tmp/site.sqlite php artisan migrate:fresh --seed && SIXPOCKET_MODE=cloud DB_DATABASE=/tmp/site.sqlite php artisan db:seed --class=DemoSeeder
   ```

   ```bash
   SIXPOCKET_MODE=cloud DB_DATABASE=/tmp/site.sqlite php artisan serve --port=8000 --no-reload
   ```

2. The PC, with an empty database (pairing fills it):

   ```bash
   touch /tmp/hub.sqlite && SIXPOCKET_MODE=hub DB_DATABASE=/tmp/hub.sqlite php artisan migrate
   ```

   ```bash
   SIXPOCKET_MODE=hub DB_DATABASE=/tmp/hub.sqlite SIXPOCKET_WEBSITE=http://127.0.0.1:8000 php artisan serve --port=8001 --no-reload
   ```

3. Pair it: run `hub-pair` with the website's database, then open `http://127.0.0.1:8001` and type the code.

   ```bash
   SIXPOCKET_MODE=cloud DB_DATABASE=/tmp/site.sqlite php artisan sixpocket:hub-pair six-pocket
   ```

4. Start the PC's sync loop. Stop it (Ctrl+C) to see what happens without internet.

   ```bash
   SIXPOCKET_MODE=hub DB_DATABASE=/tmp/hub.sqlite SIXPOCKET_WEBSITE=http://127.0.0.1:8000 php artisan sixpocket:sync --loop
   ```

### End-to-end check

With both servers from steps 1 and 2 running on fresh databases (don't pair or start a sync loop yourself; the script does both), this:

- pairs the PC and starts a walk-in on Pool 1, then waits for the website's map to show it
- books Pool 2 tomorrow on the website, then waits for the PC to stop offering that time
- stops the sync loop, checks the PC's offline banner, then after a minute checks that the website has paused today and only today
- restarts the loop and checks "Back online." and that today reopens

```bash
SITE_DB=/tmp/site.sqlite PC_DB=/tmp/hub.sqlite node tests/Browser/hub-flow.mjs http://127.0.0.1:8000 http://127.0.0.1:8001
```

It takes about two minutes. The club has to be open while it runs, because the pause only applies then; late at night, set a later closing time in the website's `opening_hours` before pairing.

### Match check

This one plays a whole match on fresh databases: a member books, staff start it on the PC with the code as two teams with a guest, split the bill, and then a phone runs a table from the website's **Tables** page. Start the website with the four `SMS_` settings from the browser check above; the script plays the SMS service itself. A slot has to be free today.

```bash
SITE_DB=/tmp/site.sqlite PC_DB=/tmp/hub.sqlite node tests/Browser/match-flow.mjs http://127.0.0.1:8000 http://127.0.0.1:8001
```

### Printing

Printing is the desktop app's: it prints straight to the printers Windows has, with no dialog and no internet. The website doesn't print.

- **Printers** in the top bar chooses the printer for bills and the one for kitchen slips (one printer can do both), with a test print.
- **Send to kitchen** on a bill puts every unsent café item on one numbered slip. Menu categories can be kept off the kitchen in the owner's panel.
- Removing an item that was already sent prints a **CANCEL** slip.
- A slip Windows refuses stays on the counter with **Try again** and **Dismiss**. A printer that runs out of paper after accepting a job can't be detected.

To try it without a printer, this runs a stand-in for the desktop app and records each page. Set up the two servers as in steps 1 and 2 above on fresh databases, starting the PC's with `NATIVEPHP_API_URL=http://127.0.0.1:4555/api/` added, then:

```bash
SITE_DB=/tmp/site.sqlite PC_DB=/tmp/hub.sqlite node tests/Browser/print-flow.mjs http://127.0.0.1:8000 http://127.0.0.1:8001
```

### Lights and TVs

The club's two ESP8266 relay boards run [Tasmota](https://tasmota.github.io/docs/). The club PC switches them over the local network, so they work without internet. Setting up a board is step 6 of `docs/club-pc-setup.md`.

- `php artisan sixpocket:lights --loop` runs beside the sync in the desktop app. Every second it compares what should be on (a running session, or a light put on by hand) with what each board last reported, and sends only the difference. It asks each board for its real state every 10 seconds. Timings are in `config/sixpocket.php`.
- The counter never calls a board. A silent board shows a warning after 20 seconds; play and billing carry on.
- Boards and relays are stored on the PC only (`light_boards`, `light_channels`), and the passwords are sealed. Only the owner's login can change them, under **Lights**.

To try it without boards, set up the two servers as in steps 1 and 2 above on fresh databases, then run this. It plays both boards itself:

```bash
SITE_DB=/tmp/site.sqlite PC_DB=/tmp/hub.sqlite node tests/Browser/lights-flow.mjs http://127.0.0.1:8000 http://127.0.0.1:8001
```

### The desktop app and releases

The app is built with [NativePHP](https://nativephp.com) (Electron). `.env.desktop.example` is the `.env` that goes into the installer: it has no app key or secrets. The app makes its own key on first run and keeps the PC's token in the Windows keychain.

GitHub Actions (`.github/workflows/desktop.yml`) runs the tests on Windows and builds the installer on every push; download it from the run's `sixpocket-counter-installer` artifact. To release a version the PC will update to:

1. Deploy the website first, so it understands anything new the app sends.
2. Tag the commit and push the tag:

   ```bash
   git tag v1.0.1 && git push origin v1.0.1
   ```

The workflow publishes the installer as a GitHub release, and the app installs it the next time it restarts. If the website changes in a way an older app can't follow, the counter shows "Update needed".

## First setup on the live site

1. Run the migrations and seed the club:

   ```bash
   php artisan migrate --seed --force
   ```

2. Publish the owner pages' files and link the photo folder, so menu photos and receipts can be shown:

   ```bash
   php artisan filament:assets && php artisan storage:link
   ```

3. Create the owner's login. The command asks for the name, email, mobile and password.

   ```bash
   php artisan sixpocket:create-owner
   ```

4. Add the scheduler to the server's cron, once a minute. It marks no-shows and sends WhatsApp messages every minute, and removes old customer details at 3:10 AM each night. On Hostinger this goes in hPanel under Advanced, Cron Jobs, with the path to the site's folder:

   ```bash
   * * * * * cd /path/to/sixpocket && php artisan schedule:run >> /dev/null 2>&1
   ```

5. Before the counter can take payment, sign in as the owner and fill in, from the client's accountant:
   - **Club & GST details**: legal name, GSTIN, address, state and state code.
   - **Tax categories**: the GST rate and SAC code for each.

   The counter refuses payment and names what's missing until then, and the Club & GST details page shows the same checklist.

6. In the owner pages, set the real **Opening hours** and check the **Prices** and **Booking rules**. The seeder's hours (11 AM to 1 AM every day) are a placeholder.

7. For member login, follow `docs/sms-setup.md`. For WhatsApp booking messages, which are optional, follow `docs/whatsapp-setup.md`.

The full deploy guide for Hostinger will come with the deploy step (design doc, section 16).
