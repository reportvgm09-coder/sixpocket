# The Six Pocket

This is the booking website, counter screen and owner pages for The Six Pocket snooker and pool club, at www.sixpocket.in. It's built with Laravel 13 and MySQL, and runs on Hostinger web hosting.

- **The design**: `docs/superpowers/specs/2026-12-11-sixpocket-booking-design.md`
- **The approved phone prototype**: `docs/design/prototype/sixpocket-mobile.html`. Open it in a browser.

## What's built so far

The sign-in pages for staff and the owner are done:

- **`/login`**: staff and the owner sign in with a mobile number or an email.
  - The owner lands on `/admin` and staff land on `/counter`.
  - After 5 wrong passwords, that number or email is locked for a minute.
  - "Keep me signed in on this device" is ticked by default, so the counter device stays signed in.
  - A switched-off login is signed out the next time it opens a page.
- **`/forgot-password`**: sends a reset link to a login's email. Staff who sign in with a mobile number ask the owner instead.
- **`/counter` and `/admin`**: placeholders for now.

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

The full deploy guide for Hostinger will come with the deploy step (design doc, section 16).
