# The Six Pocket: booking website and club counter — design

- **Status:** draft, waiting for approval
- **Date:** 11 Dec 2026
- **Stack:** Laravel and MySQL on Hostinger web hosting
- **Visual reference:** `docs/design/prototype/sixpocket-mobile.html` is the approved phone prototype. The build should look and behave like it.

Sections marked **[my call]** are decisions the designer made that nobody discussed. Section 20 lists the questions put to the client and their answers.

---

## 1. What this is and why

The Six Pocket is a snooker and pool club that also has PS5s and a café. The owner runs two clubs and plans more. This project is for the first club:

- 2 snooker tables at ₹360 an hour
- 2 pool tables at ₹180 an hour
- 2 PS5s at ₹200 an hour for one player, or ₹250 an hour for two

It has three parts:

1. **A booking website** at www.sixpocket.in, built for phones first. A customer sees a 3D map of the club with each table's live status. They tap a table and book it without signing up, typing only a name and mobile number. They pay at the club.
2. **A counter screen** for staff to run the floor:
   - start and stop walk-in sessions
   - check in online bookings
   - add café items to a table's bill
   - close the bill
3. **Owner pages** for:
   - prices and opening hours
   - tables, booking rules and the café menu
   - staff logins
   - daily takings

**Why walk-ins go through the same system:** most players walk in. If the website doesn't know a walk-in is on Table 1, it sells Table 1 online and two groups turn up for the same table. So every walk-in, booking and bill runs through one system. That keeps the website's availability true. The live map then turns that accuracy into a reason to book online.

**How it should feel:** premium and playful. The table lamps light up when a table is in use, and a small player is shown playing at it. It must still load fast on a mid-range Android phone over 4G, because about 98% of bookings will come from phones.

## 2. Goals, non-goals, anti-goals

### Goals

1. **Fast booking.** A customer goes from opening the site to a confirmed booking in under a minute. They type only a name and a mobile number. Everything else is a tap.
2. **Honest availability.** The website never offers a table or console that is in use, booked, blocked or outside opening hours.
3. **No double bookings.** Two people can't book the same table for overlapping times, even if they press Book at the same moment.
4. **The counter runs the evening.** Staff can handle every walk-in, booking, café item and bill from the counter screen.
5. **The owner manages the club without a developer.** That covers prices, hours, booking rules, tables (including their place on the map), the café menu and staff.
6. **Light pages.** The homepage's first load stays at about 250 KB transferred. The prototype is about 220 KB.
7. **Ready to grow.** Database tables and code are organised by club from day one. Café orders, stock and the second club can then be added without a rebuild.

### Non-goals

These are not in this version. The design must not block any of them.

- Online payment (Razorpay or UPI). Customers pay at the club.
- Customers ordering café items from their phones, a kitchen screen, and stock or inventory. These come later.
- OTP checks, and SMS or WhatsApp messages sent automatically by the system.
- A customer website for the second club. The data model is ready for it.
- Customer accounts, loyalty points, memberships and tournaments.
- Different prices by time of day or weekday.
- A native app.

### Anti-goals

These are things to actively avoid.

- **No 3D library or 3D model files on the customer site.** The 3D is CSS transforms plus images rendered in advance (see section 12).
- **No sign-up wall, no forced account, no upfront payment.**
- **No crossed-out or greyed-out times.** The time picker shows only times that can actually be booked.
- **No customer names or phone numbers on the public site.** The live map shows status and times only.
- **The counter's common actions never take more than two taps.** Those are start, check in, and stop and bill.

## 3. Constraints

**Hosting**
- Hostinger web hosting, which is shared hosting. The Business plan is recommended because it gives SSH, Composer, PHP 8.2 or newer, MySQL or MariaDB, cron and free SSL. Check the plan page before buying.
- The plan isn't bought yet, so everything is built and tested locally first.
- Assume the server has no websockets, no long-running workers and no Node.js. That means:
  - Live updates use polling.
  - Background work runs on the request or from cron.
  - Front-end files are built before deploying.

**Other constraints**
- **Domain:** sixpocket.in, bought from Hostinger.
- **India:** time zone Asia/Kolkata, which has no daylight saving. Money is ₹. Phone numbers are +91 and 10 digits. A privacy notice is required under the DPDP Act 2023.
- **Devices:**
  - Customers use mid-range Android phones over 4G.
  - Counter staff use a tablet or laptop at the counter. The counter screen also works on a phone.
- **Users:** the owner and staff are not technical.
- **Third-party models:** the client supplied a snooker table model, a pool table model and a PS1-style character model. Nobody has yet confirmed that their licences allow commercial use (see section 12).

## 4. Approaches considered and what was picked

### 4.1 How to build it

| | Plain PHP | **Laravel (picked)** | WordPress + booking plugin |
|---|---|---|---|
| Hosting | Any Hostinger web plan. Upload and go. | Needs SSH and Composer, so the Business plan. | Any plan. |
| Built in | Nothing. Login, roles, security and database changes are all hand-written. | Login, roles, migrations, scheduler, validation, rate limiting, CSRF protection and tests. | Booking forms only. |
| Growth | Fine for a booking site. Grows messy as café management and more clubs are added. | Built for exactly that growth. Any PHP developer can take it over. | Can't do the live map or the counter screen. |
| Customer speed | Same as Laravel. | Same. The 3D runs in the browser either way. | Slower, because of theme and plugin weight. |

**Plain PHP was recommended at first.** The owner then said this should grow into full club management, starting with café orders and stock. That changed the pick to **Laravel**.

**The cost:** about 50 MB of framework files on the server, and a hosting plan with SSH. **WordPress was ruled out** because no plugin can do the live map or the counter screen.

### 4.2 What pressing "Book" does

- **Picked: a real booking system.** The slot is locked so nobody else can take it. Staff see every booking.
- **Rejected:** a booking request sent to the club's WhatsApp and confirmed by hand. It was cheaper, but two people could ask for the same slot.

### 4.3 How much the staff side does

- **Picked: a live counter screen** (section 7). It shows all six stations, runs walk-in timers, handles check-ins and billing, and keeps the website accurate.
- **Rejected:** a bookings list with a "block table" button. It was smaller, but the website would only be as accurate as staff were diligent.

### 4.4 Café billing

- **Picked: one bill.** Food and drinks go on the table's running bill. One owner-edited menu feeds both the counter screen and the website menu.
- **Rejected:** the café billing separately.

### 4.5 Homepage direction

Three directions were mocked up:

- **A · Spotlight:** a cinematic table under a hanging lamp.
- **B · Checkered:** loud type and a flipping checkered wall.
- **C · Live floor:** a 3D map of the club with live statuses.

**Picked: C.** B's scrolling price tapes and price cards are kept further down the page. The phone version of C then went through several rounds with the client, and the result is the prototype.

## 5. The customer website

### 5.1 Pages

**`/` Home** is one page. From the top:

1. **Header:** the logo, an "Open now" or "Closed · opens 4 PM" pill worked out from the opening hours, and a menu button.
2. **Live floor map** (5.3), with filter chips: All, Snooker, Pool, PS5.
3. **Station cards:** one per table or console, each showing status and a note, for example "Free at 8:40 PM".
4. **A "Book a table" bar** fixed to the bottom of the screen.
5. **Prices:** two scrolling price tapes, then price cards.
6. **Café:** a sideways-scrolling row of menu items, plus a "Full menu →" link.
7. **Visit:** the address, the hours, and Call, WhatsApp and Directions buttons.
8. **Footer:** the privacy notice link, and credits for the 3D models if their licences need them.

**The booking sheet** is a panel that slides up over the home page. The page never reloads during booking. **[my call]** `/?book=snooker-1` opens the sheet with that table chosen, so the club can share direct links.

**`/menu`** is the full café menu, grouped by category.

**`/b/{code}?k={token}`** is the booking page. It shows:
- the same content as the confirmation screen
- the booking's current status: booked, checked in, cancelled or no-show
- a **Cancel booking** button, until the start time

The share message and the confirmation screen both link to this page. The token is long and random, so a 4-digit code alone can't open someone else's booking.

**`/privacy`** is the privacy notice (section 13).

**Desktop [my call]:**
- The same single column, centred, up to about 520 px wide, with the map a little larger.
- The booking sheet becomes a panel on the right.
- About 2% of visitors use desktop, so no separate design.

### 5.2 Look and feel

All of this comes from the logo and the prototype:

- **Colours:** black background, neon pink `#FA026B`, and the checkered-flag motif.
- **Fonts:**
  - Saira Condensed, weights 700–900, for headings.
  - Saira, weights 400–600, for body text.
  - Both are self-hosted woff2 files, with a separate small subset for the ₹ sign.
- **Status colours:**
  - free: green `#2EE59D`
  - in use: pink
  - booked soon: amber `#FFC247`
- **Touch targets:** every button is at least 44 px tall.
- **Reduced motion:** when the phone asks for reduced motion, the player, the flicker and the tapes stop. Lights still show on or off.
- **Language [my call]:** English only at launch. All text lives in Laravel language files, so Hindi can be added later.

### 5.3 The live floor map

**Layout.** It follows the owner's drawing, corrected in review. The room is seen from above at an angle:

- **Left wall, top to bottom:** café and reception counter, then the entry, then PS5 1 and PS5 2. Each PS5 bay has a TV on the wall and a seat facing it.
- **Upper half:** Snooker 2 at the far end, and Snooker 1 below it, nearer the entry.
- **Lower half:** Pool 1 on the left and Pool 2 on the right, both standing lengthways.

Seed positions, in prototype map units (the map is about 320 × 530):

| Station | x | y | w | h | Label |
|---|---|---|---|---|---|
| Snooker 1 | 85 | 158 | 220 | 120 | left of the table |
| Snooker 2 | 85 | 12 | 220 | 120 | above the table |
| Pool 1 | 93 | 330 | 80 | 142 | below the bottom end |
| Pool 2 | 232 | 328 | 80 | 142 | below the bottom end |
| PS5 1 | 6 | 400 | 66 | 58 | outside the map, left |
| PS5 2 | 6 | 468 | 66 | 58 | outside the map, left |

**Who can change what:**
- **Stations:** the owner can change name, position, size, rotation and label side from the owner pages (section 9).
- **Fixtures:** the café counter (at 6, 63, size 34 × 185, with "CAFÉ · RECEPTION" written on it and no pop-up label) and the entry are seed data. Only a developer changes them.

**How it's drawn:**
- Each station is built with CSS 3D boxes. The table tops use textures baked from the client's models.
- Balls are small images, also baked from the models. A free table shows a full rack. A table in use shows balls spread mid-game.

**States:**

| State | When | Looks like | Card note |
|---|---|---|---|
| In use | A session is running on it | The lamp is on and warm light falls on the cloth. The character plays a shot on a loop: lines up, takes practice strokes, strikes, and the cue ball rolls. On a PS5, the screen is on and the character sits with a controller. | "Free at 8:40 PM", or "In use" if the session has no expected end |
| Booked soon **[my call: within 60 min]** | Free now, but a booking starts within 60 minutes | Lights off, amber dot | "Booked at 8:30 PM" |
| Free | Anything else | Lights off, no player, full rack. A PS5's screen is off. | "Free now" |
| Not available | Staff or the owner blocked it | Dimmed | "Not available" |

**When the club is closed:**
- The whole map is dark and the header says "Closed · opens 4 PM".
- Booking still works for future opening times.

**Interaction:**
- Tapping a station or its card opens the booking sheet with that station chosen.
- The filter chips highlight one game.

**Live refresh:**
- The page asks `GET /api/live` every 20 seconds, but only while the tab is visible and the map is on screen.
- The answer is about 1 KB of JSON: each station's state and note, plus the open or closed pill. The server caches it for about 5 seconds.

**Data-driven:** station positions, sizes, labels and rates come from the database, not from code.

### 5.4 Booking flow

The booking sheet has three steps. Its top shows a small 3D close-up of the chosen station:

- The lights are on if the station is in use.
- A caption reads "Lights on · in use till 8:40 PM" or "Lights off · free right now". On a PS5 it says "Screen on" or "Screen off".
- The close-up shrinks out of the way when the form scrolls.

**Step 1 · Pick a time**
- **Game:** Snooker, Pool or PS5. PS5 also asks: 1 player (₹200 an hour) or 2 players (₹250 an hour).
- **Table:** Table 1, Table 2 or Any. The default is Any, unless the customer came from tapping a station.
- **Date:** Today, Tomorrow and the day after. That is the current business day plus the next two (5.5). Each chip shows the date, for example "10 Dec".
- **Start time:** in 30-minute steps within opening hours. A start time is shown only if **all** of these are true:
  - It is after the current time.
  - The booking can end by closing time.
  - The station is free from that start for at least the shortest duration, 1 hour (section 6).

  The heading shows how many times are free ("5 free").

  If none are free, the message reads "No free times left on this day. Try another day, or pick 'Any'." The Continue button is then disabled.
- **Duration:** 1, 1½, 2 or 3 hours. Only lengths that fit before the station's next booking, block or closing time are offered.
- **Price:** shown at the bottom and updated live. It is duration × hourly rate, for example 2 h snooker = ₹720.
- **With "Any":**
  - A time shows if any station of that game is free from it.
  - When the customer confirms, the server assigns the lowest-numbered station that fits the chosen duration.
  - The confirmation names the station.

**Step 2 · Your details**
- **Name:** 2–40 characters.
- **Mobile:** a fixed +91 prefix, then 10 digits starting with 6–9. The field opens the number keypad.
- A summary of the booking, then "Pay at the club".
- A line under the button: "By booking you agree to our privacy notice", with a link.
- A hidden honeypot field to catch spam bots (section 13).

**Step 3 · Booked**
- **The essentials:** a booking code (for example SP-4821); the station, date and time, duration and price; and the line "Your table is held for 15 minutes after the start time."
- **Buttons:**
  - **Share on WhatsApp:** a `wa.me` share with the details and the booking-page link.
  - **Directions:** the Google Maps link from settings.
  - **Add to calendar:** downloads an .ics file.
- **Animation:** the close-up's lights flicker on, which replaces a tick icon.
- **The booking page** shows the same content again later (5.1).

**Errors**
- **The slot was taken between viewing and pressing Book:** the message reads "Someone just booked that time." The time list refreshes, and the name and number stay filled in.
- **The number already holds 2 upcoming bookings:** the message reads "This number already has 2 upcoming bookings. Call or WhatsApp us to book more." It shows the club's Call and WhatsApp buttons.
- **Rate limited:** "Too many tries. Please wait a few minutes or call us."
- **Network failure:** the customer can retry and their details are kept. The server ignores a double submit, using a one-time token in the form.

### 5.5 Booking rules and settings

The owner can edit every setting below. The defaults are:

| Setting | Default |
|---|---|
| Booking window | 3 business days: today and the next two |
| Start-time step | 30 min |
| Durations offered | 1, 1½, 2, 3 h |
| Shortest booking | 1 h |
| Most upcoming online bookings per phone | 2 |
| No-show grace period (table held after start) | 15 min |
| Hold for an open-ended walk-in | the next 60 min, rolling forward (section 6) |
| "Booked soon" threshold on the map | 60 min **[my call]** |
| Billing minimum | 30 min |
| Rates | Snooker ₹360/h, Pool ₹180/h, PS5 ₹200/h (1 player) or ₹250/h (2 players) |
| Opening hours | per weekday: open time and close time, or closed |
| Special days | a date can be closed, or given its own hours |
| How far ahead staff can book phone bookings | 30 days **[my call]** |

**Business day [my call].** A day runs from opening time to closing time, even past midnight.

- **Example:** the club is open 11 AM to 2 AM on Friday.
  - A 12:30 AM start belongs to Friday in the date picker.
  - It appears in the times grid under a small "After midnight" heading.
- **At 1 AM**, "Today" still means the night in progress until closing.
- **Closing time:** a booking can't run past it. Staff can let a walk-in run past it.

### 5.6 Cancelling and changing a booking

- **The customer** can cancel from the booking page until the start time. The slot is freed at once.
- **To change a booking**, the customer cancels and books again, or calls or WhatsApps the club.
- **Staff** can do all of these from the counter screen:
  - move a booking to another time or table, under the same availability rules
  - cancel any booking, with an optional reason
  - create bookings for phone callers (section 7)

## 6. Availability and slot locking

### 6.1 What makes a station unavailable

A station is unavailable for a time range **[start, end)** if any of the following overlaps it.

1. **A booking that hasn't been checked in yet, over its booked window.**
   - Once the start time plus the grace period has passed and nobody has checked in, it is treated as a no-show and stops blocking.
   - This is worked out **when the availability is read**, so it does not depend on cron having run.
2. **A running session**, which covers walk-ins and checked-in bookings:
   - It blocks from its start to its expected end, if one was set.
   - If there is no expected end, it blocks up to **now + 60 minutes**. That hold rolls forward until staff press Stop.
   - If the session runs past its expected end, it is treated the same way: blocked until now + 60 minutes.
3. **A block** set by staff or the owner, for example for maintenance. It has a start and an end.
4. **Opening hours.** Time outside them is unavailable, including special days.

**Once a session ends**, it stops blocking, even if it was a booking that finished early. The station is then offered again straight away.

### 6.2 No double bookings

Every write that claims time on a station runs inside one database transaction:

- a customer booking
- a staff booking
- starting a walk-in
- checking in a booking
- moving a booking or a session
- adding a block

**Inside the transaction:**
1. Lock the station rows involved with `SELECT … FOR UPDATE`. For "Any", lock all stations of that game, in id order, so two requests can't deadlock.
2. Check availability again.
3. Write the row.

**Result:** two requests for the same station at the same moment run one after the other. The second sees the first one's booking and gets "Someone just booked that time." The tables must use InnoDB.

**Per-phone limit:** the 2-upcoming-bookings check runs inside the same transaction. It locks the customer row, which is found or created by phone number. That stops two simultaneous bookings from one number from both getting through.

### 6.3 The server decides availability

- **Where availability comes from:** `GET /api/availability?game=…&station=…|any&date=…` returns each open start time, together with the longest duration allowed from it.
- **What the client does:** only displays that answer.
- **On submit:** the server checks everything again.

## 7. The counter screen

**Where:** `/counter`, for staff and the owner.

**Device [my call]:**
- Designed for a 10-inch tablet held sideways, or a laptop.
- On a phone held upright, the cards stack.
- Staff stay logged in on the counter device ("remember me"). The owner can sign out all devices from the staff page.

**Layout:**
- One card per station, in map order. Each card shows:
  - the state
  - a big timer
  - the running amount (time plus café)
  - the customer's name, if known
  - the station's next booking
- Beside or below the cards, a **Today's bookings** list: upcoming, arrived, no-show and cancelled.
- **New online bookings** play a chime and show a badge.

**Refresh:**
- The screen asks the server for changes every 5 seconds.
- Staff actions are sent immediately, and the screen updates without waiting for the next refresh.

**Actions by state:**

| State | Main action | Other actions |
|---|---|---|
| Free | **Start** a walk-in | Block the station; make a phone booking |
| Booked (**[my call]** a booking starts within 30 minutes, or its grace period is still running) | **Check in**, which starts the timer | Cancel; move to another table or time; mark no-show early |
| In use | **Stop & bill** | Add café item; set or extend the expected end; PS5 only: switch between 1 and 2 players; move to another free station **[my call: any game]**, after which time is charged at the new station's rate |
| Not available | **Unblock** | Edit the reason or end time |

**Starting a walk-in:**
- **What staff enter:**
  - the customer's name, which is optional
  - the expected duration: open, 30 min, 1 h, 1½ h, 2 h, 3 h, or a custom end time
  - for a PS5, 1 or 2 players
- **Clash warning:** if the expected time (or the 60-minute rolling hold, for an open-ended session) runs into a booking on that station, the screen warns, for example "Amit has booked Snooker 1 at 8:30." It then offers:
  - "Move Amit's booking to Snooker 2", if that station is free for the whole booking
  - "Start until 8:30"
  - "Start anyway"

**Overruns:**
- **When:** a booking is due within 30 minutes on a station that is still in use.
- **What staff see:** the card and the bookings list show a warning, with the same "Move booking" option.

**Check-in:**
- **Early:** allowed if the station is already free.
- **Late:** allowed until the booking is marked no-show.
- **After a no-show:** staff can still check the customer in. The system makes them confirm, and checks again that the station is free.

**No-shows:**
- **When:** start time + 15 minutes, with no check-in.
- **How it's marked:** a cron job marks it every minute. The availability rules already ignore it before that (6.1).
- **What staff see:** the booking stays visible in the list, greyed out.

**Phone bookings:**
- **What staff do:** create a booking for a caller using the same time picker. The source is recorded as "phone".
- **Mobile number:** required.
- **Rules:** staff phone bookings skip the 2-per-phone limit, and can be made up to 30 days ahead.

**Café-only bill:** for café customers who aren't playing. It has no station.

**Activity log:** every action is recorded with who did it and when.

## 8. Billing

**Time charges:**
- **Per minute:** the hourly rate ÷ 60. The session length is rounded to the nearest whole minute.
- **Minimum:** 30 minutes (a setting). It applies to the whole session.
- **Rounding:** each time line is rounded to the nearest rupee.
- **Examples:**
  - Snooker for 1 h 12 min = 72 × ₹6 = **₹432**.
  - Pool for 20 min is charged the 30-minute minimum, 30 × ₹3 = **₹90**.

**PS5 player switches:**
- When a PS5 session switches between 1 and 2 players, it is split into parts.
- Each part is charged at its own rate, and each becomes its own line on the bill.
- The 30-minute minimum applies to the session as a whole. **[my call]** Any shortfall is charged at the rate of the last part.

**Online bookings [my call, waiting for the client's OK: question 1]:**
- **The rule:** charge whichever is larger, the booked time or the minutes played. Example: someone books 2 hours, plays 1 hour 20 minutes, and pays for 2 hours. Time past the booking is charged by the minute.
- **The timer starts at check-in**, so arriving late doesn't cost the customer.
- **Staff can still give a discount** when it's fair. The usual reason rules apply.
- **Phone bookings** follow the same rule.

**Café lines:**
- Each line has an item from the menu, a quantity and a price.
- The price is copied onto the line when it's added, so a later menu change doesn't alter an open bill.
- A line can be removed before the bill is paid. The removal is logged.

**Discounts:**
- Staff can give a discount as an amount or a percentage. A reason is required.
- The owner sees every discount in the daily summary. **[my call]**

**Payment:**
- The method is recorded: Cash, UPI or Card.
- A bill can be split across two methods.

**After payment:**
- A paid bill is locked.
- Only the owner can cancel a paid bill, and must give a reason.
- A cancelled bill keeps its invoice number and is marked "Cancelled". It is never deleted, and it shows in the reports and the GST report. **[my call]**
- Corrections made on a later day, such as credit notes, are left to the club's accountant at launch.

**Bill output [my call]:**
- A print layout sized for 80 mm receipt printers, headed "Tax invoice".
- A "Share on WhatsApp" button. It sends the total and a link to a view-only copy of the invoice at `/i/{token}`, which uses a long random token like the booking page.

### 8.1 GST

**Decided by the client:** the club is GST-registered, and every listed price **includes GST**. ₹360 an hour is what the customer pays. The site, the booking quote and the counter all show prices that include GST.

**The website** says "Prices include GST" under the price cards.

**Every bill is a GST tax invoice.** It shows:
- **The club:** legal name, trade name ("The Six Pocket"), address, GSTIN, and state with state code.
- **The invoice:** its number, and the date and time.
- **Each line:** description, SAC or HSN code, quantity, and the amount including GST.
- **A tax summary for each rate:** taxable value, CGST and SGST. Customers are served at the club, so the supply is always within the state, and there is no IGST.
- **Totals:** a round-off line, then the total.
- **The buyer's GSTIN and name [my call]:** optional. Staff fill them in only when a business customer asks for a GST bill in their name.

**Tax categories:**
- The owner manages a short list. Each category has a name, a GST rate and a SAC or HSN code.
- Each game's rate points to a category. Each menu category points to one too, and a single item can override it.
- The seed data adds two categories, "Table and gaming time" and "Café food and drinks". **The client's accountant supplies their rates and codes.** The counter can't close a bill that includes a category with no rate set.

**The maths, for prices that include tax [my call]:**
- **Per line:**
  - The taxable value is the line's amount ÷ (1 + rate), rounded to the paisa.
  - The tax is the line's amount minus the taxable value.
  - The tax is split evenly between CGST and SGST. If there's an odd paisa, it goes to CGST.
- **Discounts:** a bill-level discount is spread over the lines in proportion to their amounts, before the tax is worked out. That way each rate's taxable value drops by the right share, even when table time and café items have different rates.
- **The total** is rounded to the nearest rupee and shown as a round-off line.
- **Nothing changes later:** the rate, code and tax figures are copied onto each line when the bill is paid. A later rate change doesn't alter old invoices.

**Invoice numbers [my call]:**
- **When:** a number is given only when a bill is **paid**, so abandoned bills never leave gaps.
- **Format:** consecutive per club, restarting on 1 April each financial year, and no longer than 16 characters, for example `SP1/2627/000123`.
- **No duplicates:** the number comes from a per-club, per-year counter that is locked while it's read (`SELECT … FOR UPDATE`). Two bills paid at the same moment can't get the same number.

**GST report** (owner pages), for any month or date range:
- the number of invoices, the first and last invoice number, and cancelled invoices
- for each GST rate: taxable value, CGST, SGST and total
- a summary for each SAC or HSN code
- invoices with a buyer GSTIN, listed separately
- CSV export for the accountant

**Money:** stored as whole paise (integers), never as floats.

## 9. Owner pages

**Where:** `/admin`, for the owner role only.

**How [my call]:** built with Filament, a Laravel admin toolkit. It produces tidy forms and lists quickly. It loads only on these pages and adds nothing to the customer site.

**Sections:**
- **Takings:**
  - For a chosen day or date range:
    - table revenue by game
    - café revenue
    - discounts and cancelled bills
    - takings by payment method
    - number of sessions: walk-in, online and phone
    - no-shows
  - CSV export.
- **GST report:** see 8.1.
- **Tax categories:** name, GST rate, SAC or HSN code (see 8.1).
- **Bills:** list, search, open a bill, cancel a paid bill.
- **Bookings:** search by code, phone or date; cancel.
- **Stations:**
  - name, game, active or inactive
  - map position, size, rotation and label side
  - a live preview of the map

  **[my call]** Positions are edited as numbers with the preview beside them. Drag-and-drop editing comes later.
- **Prices:** hourly rates for each game, and the PS5 one- and two-player rates.
- **Opening hours:** a schedule for each weekday, plus special days.
- **Booking rules:** the settings in 5.5.
- **Café menu:**
  - categories
  - items, each with:
    - name and description
    - price
    - veg or non-veg mark
    - an optional photo
    - "available today" switch
    - "show on website" switch
    - sort order
- **Staff:** add or disable a staff login, reset passwords, sign out all devices.
- **Club info:**
  - name, address, phone, WhatsApp number, Google Maps link, and the hours text shown on the site
  - GST details: legal name, GSTIN, state and state code, and the invoice prefix
- **Activity log:** read only.

**Roles:**
- **Owner:** everything, including the counter screen.
- **Staff:** the counter screen only.
- **Later:** café staff, a manager role, and roles per club.

**Staff logins [my call]:** every staff member has their own login, so the log shows who did what.

**Passwords [my call]:** the owner resets their own password by email, sent through Hostinger's mail. The owner resets staff passwords from the Staff page.

## 10. Data model (sketch)

Every table that belongs to a club carries `club_id`. Money is stored in paise.

**Club setup**
- `clubs`: name, slug, timezone, address, phone, whatsapp, maps_url, legal_name, gstin, state_code, invoice_prefix.
- `tax_categories`: club_id, name, rate_bp (the rate in basis points, so 18% is 1800), hsn_sac.
- `settings`: club_id, key, value. Holds the settings in 5.5.
- `users`: name, email, password, active.
- `club_user`: club_id, user_id, role (owner or staff).
- `stations`:
  - club_id, game (snooker, pool or ps5), number, name, active
  - map_x, map_y, map_w, map_h, rotation, label_side, sort
- `rates`: club_id, game, mode (empty, or single or double for PS5), paise_per_hour, tax_category_id.
- `opening_hours`: club_id, weekday, opens_at, closes_at, closed. If closes_at is earlier than opens_at, closing is after midnight.
- `special_days`: club_id, date, closed, opens_at, closes_at, note.

**Customers and bookings**
- `customers`: phone (stored as +91…, unique), name. **[my call]** Shared across clubs.
- `bookings`:
  - club_id, station_id, customer_id
  - code, access_token
  - source: online, phone or staff
  - mode: PS5 single or double
  - starts_at, ends_at, quoted_paise
  - status: booked, checked_in, completed, cancelled or no_show
  - checked_in_at, cancelled_at, cancel_reason
  - session_id, created_by
  - created_ip

**Floor**
- `play_sessions`: club_id, station_id, bill_id, booking_id (empty for walk-ins), started_at, expected_end_at, ended_at, started_by, ended_by.
- `session_segments`: session_id, station_id, mode, rate_paise_per_hour, started_at, ended_at.
  - A PS5 player switch closes one segment and opens the next.
  - A move to another table does the same.
- `station_blocks`: station_id, starts_at, ends_at, reason, user_id.

**Money**
- `bills`:
  - club_id, customer_name, customer_phone
  - invoice_number and financial_year (both empty until the bill is paid)
  - buyer_gstin, buyer_name
  - status: open, paid or cancelled
  - subtotal_paise, discount_paise, discount_reason, round_off_paise, total_paise
  - opened_by, closed_by, paid_at
  - cancel_reason, cancelled_by
- `bill_lines`:
  - bill_id, type (time, café or adjustment), description
  - session_segment_id, menu_item_id
  - qty, unit_paise, total_paise, minutes
  - discount_share_paise
  - the GST figures, copied at payment: tax_rate_bp, hsn_sac, taxable_paise, cgst_paise, sgst_paise
- `invoice_counters`: club_id, financial_year, last_number.
- `payments`: bill_id, method (cash, upi or card), amount_paise, user_id.

**Menu and log**
- `menu_categories`: club_id, name, sort, tax_category_id.
- `menu_items`: club_id, category_id, name, description, price_paise, veg, photo_path, available, on_website, sort, tax_category_id (empty means use the category's).
- `activity_log`: club_id, user_id, action, subject_type, subject_id, data (JSON), created_at.

**Times:** the app and the database use Asia/Kolkata. India has no daylight saving, so local times are safe to store. `clubs.timezone` is there for the future, but at launch everything is IST.

**Café orders and stock later** will add tables that point at `menu_items` and `bill_lines`, without changing them.

## 11. Front end and speed

**Stack:**
- Blade templates and plain JavaScript modules, with no React or Vue on the customer site.
- Built with Vite **on the developer's machine**.
- The built files are deployed with the code, because the server may have no Node.js.

**3D:**
- CSS 3D transforms only.
- The map does no work while it's off screen or the tab is hidden.
- Animations stop when the phone asks for reduced motion.

**Budget:**
- The homepage's first load is about **250 KB transferred** at most. That covers HTML, CSS, JavaScript, fonts and images.
- On a mid-range Android phone over 4G, the main content appears within 2.5 seconds (Lighthouse mobile performance of 90 or more).
- The prototype's numbers, for comparison:
  - images, about 104 KB
  - fonts, about 95 KB
  - code, about 20 KB gzipped

**Caching:**
- Built files have hashed names and are cached for a long time (set in `.htaccess`).
- HTML is not cached.
- `/api/live` is cached on the server for about 5 seconds.

**Accessibility:**
- The station cards are the accessible version of the map.
- Status is always written in text, never shown by colour alone.
- Every form field has a label.

**Without JavaScript [my call]:** the page still shows the station list, prices, menu and contact buttons, with "Call or WhatsApp to book".

**Search basics [my call]:**
- page title and description
- an Open Graph image
- LocalBusiness structured data: address, hours, phone
- a sitemap

## 12. 3D assets and licences

**Where the images come from:**
- **Tables and balls:** the cloth, wood and ball textures are cut from the client's snooker and pool models and baked into small WebP images. In total they come to about 43 KB. Pool tables use the same bright green cloth as snooker, as the client asked.
- **The character:** rendered in advance from the client's PS1-style model, using Three.js in headless Chromium. Three sprite sheets come to about 60 KB:
  - taking a shot: 10 frames
  - seated, seen from the side: 4 frames
  - seated, seen from behind: 4 frames
- **The pipeline** is in `docs/design/asset-pipeline/`. The baked images are in `docs/design/assets/`.
- **The model files** (about 350 MB) are kept out of the repo and are never served.

**Licences (launch blocker):**
- Before launch, the client confirms that each of the three models may be used commercially.
- If a licence is CC-BY, the footer credits the author.
- If a model can't be used:
  - For a table, draw the texture instead.
  - For the character, use a simple silhouette player.

## 13. Security, privacy and abuse

**Booking endpoint:**
- rate limited by IP (about 10 bookings an hour) and by phone number
- a honeypot field
- full server-side validation
- the 2-upcoming limit per phone

If spam shows up, Cloudflare Turnstile or an OTP can be added later.

**Repeat no-shows [my call]:**
- The counter screen flags a number with 2 or more no-shows.
- The owner can block a number from booking online.

**Staff and owner logins:**
- Sign in with a mobile number or an email, so staff don't need an email address.
- Laravel auth with hashed passwords.
- After 5 wrong passwords, that number or email is locked for a minute.
- "Keep me signed in on this device" is ticked by default, for the counter device.
- Login attempts are throttled.
- HTTPS only, with secure cookies.

**Booking pages:** opened by a long random token, never by the short code alone.

**Privacy notice [my call]:**
- **What's collected:** name and mobile number.
- **Why:** to hold the booking and contact the customer about it.
- **How long:** 12 months, then anonymised.
- **Deletion:** customers ask the club. The owner can delete a customer's data from the owner pages.

**Backups [my call]:**
- Hostinger's plan backups.
- A nightly database dump by cron to a folder outside the website, keeping the last 14.

**Errors:** written to a log file. Visitors never see technical error details.

## 14. Scheduled jobs

Hostinger cron runs `php artisan schedule:run` every minute. It does three things:

- **Every minute:** mark no-shows (start time + grace period passed, no check-in).
- **Nightly:** database backup (section 13).
- **Nightly:** anonymise customer data older than the retention period.

Availability never depends on cron having run (6.1).

## 15. Testing

**Automated tests (Pest):**
- **Availability:**
  - opening hours, including past midnight and special days
  - bookings, the no-show grace period, and walk-ins with and without an expected end
  - overruns and blocks
  - "Any" assignment and duration limits
  - the 2-per-phone limit
- **Concurrency:** two booking requests for the same slot at once produce exactly one booking. This is tested with two separate database connections.
- **Billing:**
  - per-minute charging and rounding
  - the 30-minute minimum
  - PS5 player switches
  - café lines, discounts and payments
  - the online-booking rule (question 1)
- **GST:**
  - working out tax from prices that include it, at two different rates on one bill
  - spreading a discount across lines
  - the round-off line
  - invoice numbers: consecutive, no gaps, restarting on 1 April, and no duplicates when two bills are paid at once
  - cancelled invoices staying in the GST report
- **Roles:** staff can't open the owner pages.
- **Clock:** "now" is frozen in tests with `Carbon::setTestNow`.

**In a real browser (Playwright, phone size):**
- a full booking from the map, including the "just taken" path
- the counter flow: start, then add a café item, then stop and bill, then pay

**Page weight:** a script fails the build if the homepage goes over budget.

## 16. Deployment

- **Server:** Hostinger Business web hosting, PHP 8.3, MySQL 8 or MariaDB, SSH.
- **Folders:** the Laravel app lives outside `public_html`, and `public_html` serves Laravel's `public` folder.
- **Production settings:** `.env` with `APP_DEBUG=false` and HTTPS forced.
- **Cron:** one cron entry for the scheduler.
- **Each deploy:**
  1. Get the code with `git pull` over SSH, or by upload.
  2. `composer install --no-dev`
  3. `php artisan migrate --force`
  4. Cache the config, routes and views.

  The front end is built before deploying.
- **First setup:** an artisan command creates the owner account. A seeder adds the club, its 6 stations with map positions, the rates, and the opening hours.
- **Guide:** a written step-by-step deploy guide for the developer, in the README.

## 17. Content needed from the client before launch

- **Contact and location:**
  - the club's address and Google Maps link
  - phone and WhatsApp numbers
  - opening hours, including late nights
- **Café menu:** with prices. Photos are optional.
- **People:** the owner's email for login, and staff names.
- **Licences:** confirmation for the three 3D models.
- **Graphics:** the logo as a vector file (SVG or PDF), if one exists.
- **GST details:**
  - the legal name, GSTIN, and registered address with state
  - from the club's accountant: the GST rate and SAC or HSN code for table and gaming time, and for café items. If different café items need different rates, which ones.
- **Hardware:** a tablet or laptop with a current browser for the counter. An 80 mm receipt printer is optional.

## 18. Later: designed for, not built

- **Café orders from phones and stock tracking.** Menu items already have IDs and bill lines point to them. Stock adds stock items, units, purchases, and deductions when a bill line is added.
- **Online payment.** Bookings gain a payment status.
- **WhatsApp or SMS messages** for confirmations and reminders.
- **The second club.** Its customer site would sit at `/c/{slug}` or on a subdomain, with a club switcher. The data model already supports it.
- **A day timeline on the counter screen:** one row per station, from now to closing.
- **Drag-and-drop map editing** for the owner.
- **Peak or weekend prices.** The rates table can gain time windows.
- **Memberships, loyalty and tournaments.**

## 19. Left to the builder

- **Formats and wording:**
  - The booking code format: short, unique, easy to read out on a call (like SP-4821), with no look-alike characters. The database enforces uniqueness.
  - The exact wording of messages, in the prototype's tone.
- **Look:** the counter screen and owner pages, within the brand.
- **Technology choices:**
  - the counter screen's technology (Livewire, or plain JavaScript with JSON). It must meet the two-tap rule and the 5-second refresh.
  - the Filament version, other packages and the folder structure
- **Hosting setup:**
  - how `public_html` points at Laravel's `public` folder, following Hostinger's current docs
  - the cache headers
- **Tuning:**
  - exact polling intervals, within the ranges above
  - rate-limit numbers
- **Tests:** test tooling details.

## 20. Questions for the client

1. **Billing online bookings:** booked time as the minimum, or only the minutes played? Not answered yet. The design uses the booked time as the minimum (section 8) unless the client says otherwise.
2. **GST: answered.** The club is GST-registered and all listed prices include GST (section 8.1).
