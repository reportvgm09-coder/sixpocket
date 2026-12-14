# The Six Pocket

This is the booking website, counter screen and owner pages for The Six Pocket snooker and pool club, at www.sixpocket.in. It's built with Laravel 13 and MySQL, and runs on Hostinger web hosting.

- **The design**: `docs/superpowers/specs/2026-12-11-sixpocket-booking-design.md`
- **The approved phone prototype**: `docs/design/prototype/sixpocket-mobile.html`. Open it in a browser.

## What's built so far

**Sign-in** for staff and the owner:

- **`/login`**: staff and the owner sign in with a mobile number or an email.
  - The owner lands on `/admin` and staff land on `/counter`.
  - After 5 wrong passwords, that number or email is locked for a minute.
  - "Keep me signed in on this device" is ticked by default, so the counter device stays signed in.
  - A switched-off login is signed out the next time it opens a page.
- **`/forgot-password`**: sends a reset link to a login's email. Staff who sign in with a mobile number ask the owner instead.

**The counter screen** at `/counter`, for walk-ins, café and billing:

- All 6 tables and consoles on one screen, refreshed every 5 seconds. A table in play glows, with a ticking timer and its running charge.
- **Start** a table in two taps, with an optional name, expected end, and 1 or 2 players on a PS5.
- **More**: change the expected end, switch a PS5 between 1 and 2 players, or move the group to another free table. Each part is charged at its own rate.
- **Block** a table for a repair or a private event, until a time or until it's unblocked.
- **Stop & bill**: time is charged per minute with a 30-minute minimum, and café items go on the same bill. A café bill can also be opened on its own.
- **Payment**: a discount with a reason, then cash, UPI or card, or a split between two. An optional buyer GSTIN gives a business GST bill.
- Every paid bill is a **GST tax invoice** with the next number in the financial year (`SP1/2627/000001`). Every action is logged with who did it.

**The customer's invoice** at `/i/{link}`: a receipt page that prints on an 80 mm roll and can be shared on WhatsApp. It is only shown for paid bills and is kept out of search engines.

`/admin` is still a placeholder. Bookings on the counter (check-in, no-shows, clash warnings) come with the booking site.

## Run it locally

You need PHP 8.3 or newer, Composer, and Node 20 or newer.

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

## Tests

```bash
./vendor/bin/pest
```

## First setup on the live site

1. Run the migrations and seed the club:

   ```bash
   php artisan migrate --seed --force
   ```

2. Create the owner's login. The command asks for the name, email, mobile and password.

   ```bash
   php artisan sixpocket:create-owner
   ```

3. Before the counter can take payment, fill in the club's GST details (legal name, GSTIN, address, state and state code) and the GST rate and SAC code for each tax category, from the client's accountant. The counter refuses payment and names what's missing until then. Until the owner pages are built, set them with `php artisan tinker`.

The full deploy guide for Hostinger will come with the deploy step (design doc, section 16).
