# Putting the website on Hostinger

How to launch www.sixpocket.in, and how to update it afterwards. Follow the steps in order the first time. Allow about two hours, plus waiting time for the domain.

The commands were tried on Linux with PHP 8.3, MariaDB and Apache, not yet on a Hostinger account. Hostinger moves its menus around, so if a page looks different from this guide, follow the page.

In the commands, replace:

- `u123456789` with your Hostinger username
- `SERVER-IP` with the address on hPanel's SSH page

## What you need

- **A Hostinger web hosting plan with SSH.** The design recommends Business. Before paying, check that the plan lists SSH, MySQL, cron jobs and PHP 8.3 or newer, and look at the renewal price. If you can choose a server location, pick India, or the nearest one.
- **The domain** sixpocket.in.
- **A Windows PC with this project on it.** It builds the site's styles and scripts.
- **From the client:** the club's address, phone and WhatsApp numbers, Google Maps link, real opening hours, menu, and the owner's email.
- **From the client's accountant:** the legal name, GSTIN, registered address, state and state code, and the GST rate and SAC code for table time and for café items.

Member login by SMS needs a registration that can take days. Start [sms-setup.md](sms-setup.md) now. The site can launch without it.

## 1. Prepare the hosting in hPanel

1. **Website:** add sixpocket.in as a custom PHP/HTML website, not WordPress. Connect the domain.
2. **SSL:** under **Security**, **SSL**, install the certificate and wait until it's active. Then turn on **Force HTTPS**.
3. **PHP version:** under **Advanced**, **PHP Configuration**, choose **PHP 8.3**.
4. **PHP extensions:** on the same page, make sure these are on: `intl`, `gd`, `mbstring`, `pdo_mysql`, `zip`, `fileinfo`, `curl`, `dom`, `xmlreader`.
5. **PHP options:** on the same page:
   - In **disableFunctions**, remove only `proc_open` from the list and save. Hostinger switches it off on new accounts. Without it, Composer stops with an error. The scheduler is worse: it says everything is done while running nothing.
   - Set `upload_max_filesize` to at least `12M` and `post_max_size` to at least `16M`, for menu and receipt photos.
6. **Database:** under **Databases**, create a MySQL database and user. Write down the full names, including the `u123456789_` in front, and the password.
7. **Email:** create a mailbox such as `hello@sixpocket.in`. The site sends password reset links from it.
8. **SSH:** under **Advanced**, **SSH Access**, turn it on and note the IP address, port and username. The port is normally 65002.
9. **CDN:** if the plan has one, leave it off for now. The site limits bookings by visitor address, and that hasn't been checked behind a CDN.

## 2. Connect and check PHP

On your PC, open PowerShell:

```bash
ssh -p 65002 u123456789@SERVER-IP
```

Everything from here runs on the server unless it says "on your PC".

The PHP version chosen in hPanel is for the website only. The command line can have an older one, so check that this prints 8.3:

```bash
/opt/alt/php83/usr/bin/php -v
```

If there's no such file, list the versions the server has, and use the right path in place of this one everywhere below, including in `scripts/hostinger/cron.sh`:

```bash
ls /opt/alt/*/usr/bin/php
```

Make `php` mean that version, now and each time you connect:

```bash
echo "alias php=/opt/alt/php83/usr/bin/php" >> ~/.bashrc && source ~/.bashrc
```

Check that `proc_open` is on. This must print `bool(true)`. If it doesn't, go back to step 1.5.

```bash
php -r 'var_dump(function_exists("proc_open"));'
```

See which database the server runs, for step 4:

```bash
mysql --version
```

## 3. Get the code

The project goes in your home folder, outside the website's own folder, so nobody can download its settings:

```bash
cd ~ && git clone https://github.com/reportvgm09-coder/sixpocket.git sixpocket
```

Install the PHP packages:

```bash
cd ~/sixpocket && php "$(command -v composer2)" install --no-dev --no-interaction
```

It should end with "Successfully upgraded!" and a line about funding. If `composer2` isn't found or gives an error about PHP itself, download Composer and use that, here and in every later step:

```bash
curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar -o ~/composer.phar
```

```bash
cd ~/sixpocket && php ~/composer.phar install --no-dev --no-interaction
```

## 4. Fill in the settings

Create the settings file:

```bash
cd ~/sixpocket && nano .env
```

Paste this, then change the lines marked in the table. In nano, Ctrl+O then Enter saves, and Ctrl+X closes.

```ini
APP_NAME="The Six Pocket"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://www.sixpocket.in

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mariadb
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=u123456789_sixpocket
DB_USERNAME=u123456789_sixpocket
DB_PASSWORD='the database password'

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local

MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=hello@sixpocket.in
MAIL_PASSWORD='the mailbox password'
MAIL_FROM_ADDRESS=hello@sixpocket.in
MAIL_FROM_NAME="${APP_NAME}"

SIXPOCKET_CLUB=six-pocket
SIXPOCKET_MODE=cloud
SIXPOCKET_WEBSITE=https://www.sixpocket.in
SIXPOCKET_MIN_PC_VERSION=1.0.0

SMS_API_KEY=
SMS_SENDER_ID=
SMS_MESSAGE_ID=

WHATSAPP_TOKEN=
WHATSAPP_PHONE_ID=
WHATSAPP_APP_SECRET=
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_API_VERSION=v26.0
```

| Line | What to put |
|---|---|
| `DB_CONNECTION` | `mariadb` if `mysql --version` said MariaDB, otherwise `mysql` |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | From step 1.6. Keep the single quotes round the password, and choose one without a `'` in it. |
| `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | The mailbox from step 1.7 |
| `SMS_…`, `WHATSAPP_…` | Leave empty for now (step 9) |

Make the file private and create the site's secret key:

```bash
chmod 600 .env && php artisan key:generate --force
```

Keep a copy of the finished file in a password manager, never in chat, email or the repository. If `APP_KEY` is lost or changed, everyone is signed out.

## 5. Set up the database

This creates the tables, the 6 stations, the prices and the tax categories:

```bash
php artisan migrate --seed --force
```

Never run `DemoSeeder` or `migrate:fresh` on the live site. The first adds logins whose password is public, and the second deletes everything.

Create the owner's login. It asks for the name, email, mobile number and password:

```bash
php artisan sixpocket:create-owner
```

Let the website show uploaded photos. This is used instead of `php artisan storage:link`, which needs a PHP function Hostinger switches off:

```bash
ln -s ../storage/app/public ~/sixpocket/public/storage
```

## 6. Upload the styles and scripts

These aren't in the repository, so they're built on your PC.

**On your PC**, in the project folder:

1. Get the same version of the code as the server, with `git pull`.
2. Double-click **Start demo.bat**. When the site opens, `public\build` is ready and you can close the demo.
3. In PowerShell, in the project folder, upload it:

   ```bash
   scp -P 65002 -r public/build u123456789@SERVER-IP:sixpocket/public/
   ```

With PHP, Composer and Node already installed, `composer install`, `npm ci` and `npm run build` do the same as the demo. The build needs the PHP packages, so run them in that order.

## 7. Put the site on the domain

First look at what is in the website's folder:

```bash
ls -la ~/domains/sixpocket.in/public_html
```

On a new website there is only a default page. If you see anything you want to keep, stop and copy it first.

Move that folder aside, and put a link to the project's `public` folder in its place:

```bash
cd ~/domains/sixpocket.in && mv public_html public_html.old && ln -s ~/sixpocket/public public_html
```

Prepare the site for speed:

```bash
cd ~/sixpocket && php artisan optimize
```

Open `https://www.sixpocket.in`. You should see the booking page with the club map.

### If it shows an error such as 403 or 404

Hostinger doesn't describe this link in its own guides, so it might not be accepted. In that case, use the layout from [Hostinger's Laravel guide](https://www.hostinger.com/support/6152127-how-to-deploy-laravel-at-hostinger/). Here the project sits inside the website's folder, and a rule keeps visitors in `public`.

```bash
cd ~/domains/sixpocket.in && rm public_html && mv ~/sixpocket public_html && ln -s ~/domains/sixpocket.in/public_html ~/sixpocket
```

```bash
printf 'RewriteEngine On\nRewriteRule ^(.*)$ public/$1 [L]\n' > ~/sixpocket/.htaccess
```

```bash
cd ~/sixpocket && php artisan optimize
```

Every other command in this guide stays the same.

### Check that private files are private

Do this with either layout. Open both addresses, and each must say **Not found**:

- `https://www.sixpocket.in/.env`
- `https://www.sixpocket.in/composer.json`

If either shows or downloads a file, take the site down at once by renaming `public_html`. Then change the database and mailbox passwords.

## 8. Add the two cron jobs

In hPanel, under **Advanced**, **Cron Jobs**, add two jobs of the **Custom** type.

**The scheduler, every minute.** It marks no-shows, sends WhatsApp messages and removes old customer details:

```text
/bin/bash /home/u123456789/sixpocket/scripts/hostinger/cron.sh
```

If hPanel won't allow every minute, choose every 5 minutes. WhatsApp messages and no-show marks then run up to 5 minutes late. Free times are always right, because they don't depend on it.

**The backup, every night.** It needs the database login in a file of its own:

```bash
nano ~/.sixpocket-db.cnf
```

```ini
[client]
host=localhost
user=u123456789_sixpocket
password='the database password'
```

```bash
chmod 600 ~/.sixpocket-db.cnf
```

Try it by hand. It should say "Saved in" and the folder:

```bash
~/sixpocket/scripts/hostinger/backup.sh
```

Then add the cron job. Minute `30`, hour `22` is 4:00 AM in India if the server's clock is on UTC, which the `date` command shows:

```text
/bin/bash /home/u123456789/sixpocket/scripts/hostinger/backup.sh
```

It saves the database and the photos in `~/sixpocket-backups` and keeps the last 14 of each. They're on the same account as the site, so download a copy to somewhere else every week or so. They hold customers' names and numbers: keep them private.

**Check the scheduler** after a few minutes:

```bash
cat ~/sixpocket/storage/logs/scheduler.log
```

It should show a time within the last few minutes. This must print nothing:

```bash
grep -l proc_open ~/sixpocket/storage/logs/laravel-*.log
```

## 9. Fill in the club's details

Sign in at `https://www.sixpocket.in/login` as the owner, then:

1. **Club & GST details:** everything from the accountant, plus the phone, WhatsApp number, address and map link.
2. **Tax categories:** the GST rate and SAC code for each.
3. **Opening hours:** the real ones. 11 AM to 1 AM every day is a placeholder.
4. **Prices** and **Booking rules:** check them with the client.
5. **Café menu:** items, prices and photos.
6. **Staff:** a login for each person.

The counter refuses payment until the first two are done, and names what's missing.

Then, when their accounts are ready:

- Member login codes: [sms-setup.md](sms-setup.md)
- WhatsApp booking messages, optional: [whatsapp-setup.md](whatsapp-setup.md)

After any change to `.env`, run this or the site won't see it:

```bash
cd ~/sixpocket && php artisan optimize
```

## 10. Check it before telling anyone

- [ ] `http://sixpocket.in` and `https://sixpocket.in` both reach the site with a padlock.
- [ ] On a phone using mobile data, book a table, open the booking page, then cancel it.
- [ ] The live map, `/menu` and `/privacy` open, and a menu photo shows.
- [ ] **Forgot password** with the owner's email: the message arrives, and isn't in spam.
- [ ] A staff login reaches `/counter` and is refused at `/admin`.
- [ ] `~/sixpocket-backups` has a new backup the next morning.
- [ ] The client has confirmed the licences for the three 3D models (design doc, section 17).

To try billing, do it **before** the real launch and agree it with the accountant. Each paid bill takes the next GST invoice number for good, and a cancelled one stays in the GST report.

Then connect the club PC with [club-pc-setup.md](club-pc-setup.md). The pairing code is in the owner pages under **Club PC**.

## Updating the site

Always update the website before releasing a new club PC app. Choose a quiet time, ideally when the club is closed. The site shows a short "unavailable" page meanwhile. The club PC carries on by itself and catches up afterwards.

1. **On your PC:** `git pull`, run the tests, then build with **Start demo.bat** as in step 6. Don't upload yet.
2. On the server, make a backup and note the current version, in case you need to go back:

   ```bash
   cd ~/sixpocket && scripts/hostinger/backup.sh && git rev-parse HEAD
   ```

3. Close the site and get the new code:

   ```bash
   php artisan down --retry=60
   ```

   ```bash
   git pull --ff-only && php "$(command -v composer2)" install --no-dev --no-interaction
   ```

4. **On your PC:** upload the new styles and scripts:

   ```bash
   scp -P 65002 -r public/build u123456789@SERVER-IP:sixpocket/public/
   ```

5. Update the database, refresh the saved settings and open the site:

   ```bash
   php artisan migrate --force && php artisan optimize && php artisan up
   ```

6. Open the homepage, `/login` and `/counter` once.

If a step fails, the site stays closed until you run `php artisan up`. Fix the problem first, or go back.

### Going back to the version before

Use the version you noted in step 2 in place of `OLD-VERSION`:

```bash
php artisan down ; git checkout OLD-VERSION && php "$(command -v composer2)" install --no-dev --no-interaction
```

Build and upload `public/build` for that version too, then run `php artisan optimize && php artisan up`. If the update had changed the database, the old code may not work with it. Then you also need the backup, and everything recorded since is lost, so call the developer first.

Before the next update, return to the normal branch with `git checkout -`.

## Restoring a backup

This replaces everything in the live database with the backup. Make a fresh backup first.

Bookings and bills made since the backup are lost from the website. If a club PC is paired, get the developer to do this: the PC won't send again what the website had already accepted.

```bash
ls -l ~/sixpocket-backups
```

Put the file's real name and your database's name in this command:

```bash
gunzip < ~/sixpocket-backups/database-YYYYMMDD-HHMMSS.sql.gz | mysql --defaults-extra-file="$HOME/.sixpocket-db.cnf" u123456789_sixpocket
```

And for the photos:

```bash
tar -xzf ~/sixpocket-backups/photos-YYYYMMDD-HHMMSS.tar.gz -C ~/sixpocket/storage/app
```

Hostinger also keeps its own backups, in hPanel under **Backups**.

## When something goes wrong

Start with the log. The newest lines are at the end:

```bash
tail -n 40 "$(ls -t ~/sixpocket/storage/logs/laravel-*.log | head -1)" | cut -c1-300
```

| What you see | What to do |
|---|---|
| "500 Server Error" on every page | Read the log. Usually the database name or password in `.env` is wrong, or `APP_KEY` is empty. Fix it and run `php artisan optimize`. |
| A page with no styling, or "Vite manifest not found" in the log | `public/build` is missing. Do step 6 again. |
| A change to `.env` does nothing | Run `php artisan optimize`. |
| "The Process class relies on proc_open" | Step 1.5. Hostinger may have turned it off again after a PHP version change. |
| "Your Composer dependencies require a PHP version" | The command line has an older PHP. Do step 2 again. |
| No-shows aren't marked and WhatsApp messages don't go | Check the scheduler as in step 8. |
| Menu photos don't show | Run the `ln -s` command in step 5 again. |
| Reset emails don't arrive | Check the mailbox password in `.env`. If it's right, try `MAIL_SCHEME=smtp` with `MAIL_PORT=587`. |
| The counter says "No internet" but the internet works | Open the website. If it's closed, run `php artisan up`. |
