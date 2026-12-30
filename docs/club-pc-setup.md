# Setting up the club PC

The counter runs as an app on the club's Windows PC. It keeps working when the
internet drops and sends everything to the website when it comes back. Do this
once per club, in this order. It takes about 30 minutes.

## What you need

- The club's Windows PC (Windows 10 or 11, 64-bit) with the touch screen or
  monitor that sits at the counter.
- The club's internet, and the UPS (battery backup) the PC plugs into.
- A phone, to check online bookings at the end.
- Someone who can sign in to the website's server over SSH (for the pairing
  code), or the developer on the phone.

## 1. Prepare Windows

1. **A Windows account for the counter.** Create a local account named
   `Counter` (Settings → Accounts → Other users → Add account → "I don't have
   this person's sign-in information" → "Add a user without a Microsoft
   account"). Use this account for everything below.
2. **Sign in automatically.** Press Windows + R, type `netplwiz`, press Enter.
   Select `Counter`, untick "Users must enter a user name and password to use
   this computer", click OK and type the account's password twice. (If the tick
   box is missing: Settings → Accounts → Sign-in options → turn off "For
   improved security, only allow Windows Hello sign-in", then try again.)
3. **Never sleep.** Settings → System → Power → Screen and sleep: set every
   "put my device to sleep" option to **Never**. The screen may turn off; the PC
   must not sleep.
4. **Updates outside opening hours.** Settings → Windows Update → Advanced
   options → Active hours → Manually: set them to the club's hours (11:00 AM to
   1:00 AM covers most of it; Windows allows up to 18 hours). Windows won't
   restart for updates inside these hours.
5. **The UPS.** Plug the PC and the internet router into the UPS, so a short
   power cut doesn't stop the counter or the internet.
6. **Restart the PC** and check that it signs in to `Counter` by itself.

## 2. Install the counter app

1. Download the installer: on GitHub, open the repository's **Releases** page
   and download `The Six Pocket counter-x.y.z-setup.exe` from the latest
   release. (For a test build, open **Actions → Desktop app (Windows)**, pick
   the run, and download `sixpocket-counter-installer`.)
2. Run it. Windows shows **"Windows protected your PC"** because the installer
   isn't signed yet: click **More info**, then **Run anyway**. This happens once.
3. The counter opens full screen on the **Connect this PC** page. It also opens
   by itself every time Windows signs in.

## 3. Pair the PC with the website

1. Get a pairing code. On the website's server, in the site's folder, run:

   ```bash
   php artisan sixpocket:hub-pair six-pocket
   ```

   It prints a code like `K7QM-X29P`, valid for 15 minutes.
   - If the club already has a PC that is still on or has changes it hasn't
     sent, the command refuses and says so. Let the old PC finish sending (or
     accept losing what it hasn't sent) and run it again with `--force`.
     Pairing a new PC cuts the old one off.
   - If a table is running or a bill is open on the website's counter page,
     the PC refuses to connect until those are closed.
2. On the club PC, check the website address (`https://www.sixpocket.in`), type
   the code, and press **Connect**. It says "Connecting… downloading tables,
   prices, staff logins and bookings", then shows the sign-in page.
3. Staff sign in with their own mobile number and password, as on the website.

From now on the club's counter is this PC. On the website, `/counter` becomes
**Tables**, where staff and the owner can also start and stop tables, change
bills and take payment. Every action there is done by this PC, so the PC has to
be on with internet. Cash taken that way must be put in the club's drawer.

If Tables says "Update the club PC app first.", restart the PC app so it
installs the waiting update.

## 4. Check it works without the internet

Do this with the club open, so the website's pause can be seen.

1. On the PC, **start a walk-in** on any table. On your phone, open
   www.sixpocket.in: within a few seconds the table shows as in use.
2. **Unplug the internet router** (or the PC's network cable).
   - Within 15 seconds the counter shows "⚠ No internet since …" and the dot in
     the top bar turns to **Offline**.
   - Stop the walk-in and take the payment: the counter works as normal.
   - Take a phone booking for **today**: it is saved on the PC. A booking for
     **tomorrow** is refused with "No internet. Bookings for later days need the
     internet…".
3. On your phone (on mobile data), open www.sixpocket.in after a minute:
   - the top bar says **Live view paused**
   - in the booking sheet, **Today** says **Call to book**, with Call and
     WhatsApp buttons
   - **Tomorrow** still offers times
4. **Plug the router back in.** Within a few seconds the counter shows "Back
   online." and the dot says **Online**. On your phone, Today offers times
   again, and the walk-in's bill and the phone booking are on the website.

If anything here doesn't happen, note what the screen said and call the
developer.

## 5. Printers

Any 80 mm thermal receipt printer that Windows can print to will do, on USB or
the network. One printer can print both bills and kitchen slips.

1. Install the maker's Windows driver and print Windows' own test page
   (Settings → Bluetooth & devices → Printers & scanners → the printer → Print
   test page).
2. In the same place, open **Printing preferences** and set the paper to 80 mm
   roll, with the cutter on if the printer has one.
3. In the counter, press **Printers**, choose the printer for **Bills** and for
   **Kitchen slips**, and press **Test print** for each. The dashed line should
   reach both edges, and ₹ and the Hindi word should be readable.
4. Make a café bill, add an item and press **Send to kitchen**; then take a
   payment and press **Print**. Check the text size and where the paper is cut.
   Cancel the test bill with the owner's login.

Update the website before installing a new counter app on the PC.

## 6. Lights and TVs

Two ESP8266 relay boards switch the table lamps and the PS5 TVs. The counter
works without them, so this can be done later.

### The electrician's part

**A licensed electrician does all the mains wiring.** Ask them to:

- keep each board in a closed, insulated box, off the floor, with its own 5 V
  supply
- check each lamp and TV against the relays' marking, **7 A at 250 V AC**,
  including the surge when it switches on
- fit a **bypass switch** for each lamp and TV, inside the locked box, so the
  club can play if a board fails
- wire the **TV's** socket only, **never the PS5's**: cutting a console's power
  can damage its data
- wire one TV first and check that it comes on when its power returns. Some
  stay on standby; look for a "power on" setting in the TV's menu

Do the steps below **before** anything is connected to the relay terminals.

### Each board

1. Connect the board to a computer by USB. In Chrome, open
   `https://tasmota.github.io/install/`, choose **Tasmota**, and install it.
2. Give it the club's Wi-Fi name and password when asked. Use the club's
   private Wi-Fi, not the one customers use. The board needs 2.4 GHz.
3. Open the board's page (the installer shows its address), then **Tools →
   Console** (or **Consoles → Console**), and enter these one at a time:

   ```
   Template {"NAME":"Six Pocket","GPIO":[0,0,225,0,0,224,0,0,227,0,226,0,0,0],"FLAG":0,"BASE":18}
   ```

   ```
   Module 0
   ```

   It restarts. Then, with a password you choose (letters and numbers):

   ```
   Backlog PowerOnState 3; SetOption0 1; WebPassword YOUR-PASSWORD
   ```

   **A board with an ESP32 instead** (the one already on the club's wall: 30 pins,
   and a table printed on it saying 19, 18, 5, 17) needs this line in place of
   `Template` and `Module 0`:

   ```
   Backlog Gpio19 224; Gpio18 225; Gpio5 226; Gpio17 227
   ```

   Never put an ESP8266 in an ESP32's socket or the other way round, even if it
   fits: the pins are not in the same places.

4. In the router, **reserve the board's address** so it never changes.
5. On the board's page, press each of the four buttons. The matching relay
   should click, and its light on the board come on. If a relay is on when the
   page says off, repeat step 3 with 257, 256, 259 and 258 in place of 225,
   224, 227 and 226.

### In the counter

Sign in as the owner and press **Lights**.

1. Add **Tables board** and **TV board**, each with its address and password.
   Within a few seconds each says **Answering**.
2. Choose the relays:

   | Relay | Tables board | TV board |
   |---|---|---|
   | 1 | Snooker 1 | PS5 1 |
   | 2 | Pool 2 | leave empty |
   | 3 | Snooker 2 | PS5 2 |
   | 4 | Pool 1 | leave empty |

3. Press **Test** beside each. The right relay clicks on for about 3 seconds.
4. After the electrician has wired the lamps, start and stop a game on each
   table, then switch a board off and on during a game: its light should come
   back by itself.

## Day to day

- **"Kitchen slip … didn't print":** check the printer is on and has paper,
  then press **Try again**, or tell the kitchen and press **Dismiss**. The
  counter can't see that a printer is out of paper once Windows has taken the
  job: if the kitchen missed an order, open the bill and print the slip again.
- **"Light isn't answering":** the game and the bill carry on. Check the board
  has power and the Wi-Fi is up; until then, use the bypass switch in the
  locked box. Put it back afterwards, or that light no longer follows the clock.
- **Cleaning or a repair:** press **Light on** on a free table. It goes off by
  itself after 15 minutes.
- **Closing the app:** only the owner's login sees **Close app** in the top bar.
  Staff can't close or hide the counter.
- **"This PC's clock is … minutes slow/fast":** fix the time in Windows
  (Settings → Time & language → Date & time → turn on "Set time automatically"
  and press **Sync now**). Bills use the PC's clock.
- **"Update needed":** the website has moved on. Restart the PC; the app
  installs the waiting update as it closes. The counter keeps working
  meanwhile.
- **"Sync stopped: …":** the counter still works, but nothing reaches the
  website. Call the developer with the message on screen.
- **A new PC:** install the app on it and pair it with a new code (step 3).
  The website warns if the old PC still has changes it never sent.
