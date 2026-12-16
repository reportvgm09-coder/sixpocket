# Booking site: decisions made while building

These are the calls made during the build that the plan and the design left open, each with what it costs if it turns out wrong, and the small issues left for later. The plan is `2026-12-14-booking-site.md`; the rulings made while planning are in its Global Constraints.

## Rulings

- **Task 3:** added messages the plan left open — 'Pick one of the lengths shown.' (bad duration), 'Pick one of the tables shown.' (wrong station), cancel refusals ('already cancelled', 'checked in… stop the session', 'has started… call us'); blocked numbers are refused online only (spec: owner blocks online booking) — cost if wrong: wording tweaks
- **Task 4:** no "CSRF token is required" test — Laravel's CSRF middleware skips itself while running tests, so the test can't fail; CSRF stays on for /api/bookings in the app (web middleware group) — cost if wrong: none in production.
- **Task 4:** free stations show "Closed now" (not "Free now") while the club is closed — spec says the map goes dark when closed; "Free now" would invite a booking for a closed club — cost if wrong: one string.
- **Task 4:** bad request shapes on POST /api/bookings answer "Please pick a time again." and a filled honeypot "Please try again." — the plan didn't fix these texts — cost: wording.
- **Task 5:** the header is `.topbar` (was `.top`) and the booking page's code is `.ticket-code` (was `.code`), so neither clashes with the prototype's `.st .top` table tops or `.code` confirmation box — cost if wrong: none, class names only.
- **Task 5:** café photos wait for the owner pages (no upload exists yet); the homepage row shows gradient tiles with the item's initial — cost if wrong: the row looks plain until photos exist.
- **Task 5:** `/privacy` is a view route and gets the club from a view composer; the wording is mine and also discloses the IP address kept for online bookings (bookings.created_ip) — cost if wrong: the client's lawyer edits the text.
- **Task 5:** while the club is closed the hero says "Closed now · book ahead" and the filter chips drop their free counts (cards already say "Closed now") — cost if wrong: one Blade condition.
- **Task 5:** the 3D map is aria-hidden; the station cards are the accessible equivalent. Filter chips stay 36px to look like the prototype but get a 44px tap area — cost if wrong: chip CSS.
- **Task 5:** the dock's "Book a table" is a link to #visit, so without JavaScript it leads to Call/WhatsApp; site.js turns it into the sheet opener — cost if wrong: none.
- **Task 6:** the 250 KB budget counts text responses gzipped (as the live host sends them) and images and fonts as they are, because `php artisan serve` does not compress — cost if wrong: a host without compression sends about 60 KB more, still under budget.
- **Task 6:** the café counter and the entry are drawn at fixed positions in map.js, from the club's layout; the owner pages can move stations but not these yet — cost if wrong: a code edit when the second club's layout differs.
- **Task 6:** the browser check ignores the one "status of 422" console line Chrome prints for the expected "taken" refusal — cost if wrong: none, every other console error still fails it.
- **Task 6:** a refusal tied to the time, date, table or length (not only "taken") returns the sheet to step 1 with the message, keeping the name and number — cost if wrong: one branch in sheet.js.
- **Task 6:** the map's labels are buttons with tabindex -1 (the map is aria-hidden; the cards are the accessible way in); while the sheet is open the page behind it is inert, and closing it returns focus to whatever opened it — cost if wrong: none.
- **Task 7:** a no-show is marked with a conditional update (only while still `booked`), so a check-in at the counter in the same second wins without a lock — cost if wrong: none.
- **Task 7:** customers:prune also clears `blocked_at`, so a blocked number is forgotten 12 months after its last booking, as the privacy notice says; a customer with no bookings at all goes 12 months after being added — cost if wrong: a spammer blocked a year ago could book again.
- **Task 8:** staff can't mark a no-show before the start time ("It isn't 7:30 PM yet. If they aren't coming, cancel the booking instead.") — no-shows count against the number (flag at 2), so marking one early would be unfair — cost if wrong: staff cancel instead, one extra tap.
- **Task 8:** cancelling at the counter needs a reason (chips: Customer called to cancel, Booked by mistake, Club closed early, or typed) — the activity log says why a slot was freed — cost if wrong: one tap.
- **Task 8:** the board also returns `latest_online_text` beside `latest_online_id`, so the chime's toast says who booked which table when — cost if wrong: none.
- **Task 8:** StartSession is split into handle() and a static begin() that runs inside the caller's transaction; check-in locks the station (Locks::freeStation) then the booking, and CancelBooking locks only the booking, so the lock order can't cycle — cost if wrong: none.
- **Task 8:** the chime stays quiet on a device's first visit (it only records the newest id), and browsers allow sound only after the first tap on the screen; the toast shows either way — cost if wrong: one missed beep after a reload.
- **Task 8:** counter status words are Booked / Arrived / Played / Cancelled / No-show (the customer's page keeps "Missed"); the Bookings badge counts today's bookings still waiting (booked and inside the grace period) — cost if wrong: wording.
- **Task 8:** on phones Sign out moves beside the clock and the top-bar icons hide, so Bookings, Café bill and Open bills fit at 360 px (they ran 88 px off screen with the new tab) — cost if wrong: CSS only.
- **Task 9:** phone bookings open from the Bookings list ("New phone booking", one tap from the top bar) and from a phone button on each free card, not from a fourth top-bar button — the phone-width top bar is already full — cost if wrong: one extra tap.
- **Task 9:** a booking still inside its grace period counts as a clash on Start (the customer may still walk in); "Start until" is hidden once the booking's start has passed — cost if wrong: staff press "Start anyway".
- **Task 9:** "Move {name}'s booking to {table}" moves the booking and starts the walk-in in one tap; if another booking also clashes, the sheet shows that one next — cost if wrong: none.
- **Task 9:** phone-booking refusals are reworded for staff ("Enter the caller's name…", "Enter the caller's 10-digit mobile number.", "That time has just gone. Pick another."), and each opening of the sheet carries a request token, so a double tap makes one booking — cost if wrong: wording.
- **Task 9:** CounterException is no longer `final`, so BookingClash can extend it as the plan's interface says — cost if wrong: none.
- **Task 9:** the phone sheet's button reads "Book 9:30 PM ₹360" (the table choice stays visible above it), because "Book any Pool table · 12:00 AM" wrapped onto two lines on phones — cost if wrong: wording.
- **Task 10:** LockingTest leaves the RefreshDatabase transaction (DB::rollBack) so the second connection can see committed rows, and runs migrate:fresh after itself so later tests start clean; no phpunit.xml change was needed (the second connection is a copy of the default made at runtime) — cost if wrong: the MariaDB run takes about a second longer.
- **Final review:** the refusal names the date and time ("This booking is for Thu 10 Dec at 12:30 AM. Check it in on the day.") — the date alone read as today for a booking from the night before — cost if wrong: wording.

## Left for later (minor)

- **Task 6:** the sheet's recap says "1 hr" while the confirmation and booking page (BookingDetails::duration) say "1 h".
- on the phone-booking sheet, a length longer than the chosen time allows gets "That time has just gone. Pick another." instead of "Pick a length."
- checking in early doesn't warn when the booked length would run into the next booking on that table; the overrun warning shows 30 minutes before it.
- moving a running walk-in to another table doesn't check that table's upcoming bookings.
- a blocked table's card doesn't show its next booking (the Bookings list does).
