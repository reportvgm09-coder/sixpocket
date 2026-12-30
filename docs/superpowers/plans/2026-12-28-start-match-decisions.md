# Start and close a match: decisions made while building

Each line: what was decided, why, and what it costs if it was wrong.

- **Task 5:** added app/Counter/Actions.php here instead of Task 8, and the start step stores a walk-in's name nowhere (design: added on the bill) — screens are written once — cost if wrong: none for users
- **Task 1:** column match_kind not match — reserved word — cosmetic
- **Task 4:** a split bill of under ₹1 a head is refused; a line of 2 chai shared between payers shows as 'Masala chai × 2 (shared)' — GST lines stay whole — cosmetic
- **Task 6:** the counter's "split payment" fields are now called "Part cash, part UPI" — "Split" now means between players — cost if wrong: a label
- **Task 8:** a request the PC was given but never answered is sent again; the PC repeats its answer, or refuses it as too late after 30 s — without this a request lost on the way would leave the page waiting for ever — cost if wrong: staff see "Nothing was done" and press again
- **Task 8:** only a PC app of 1.1.0 or newer is handed requests; app version raised to 1.1.0 here instead of Task 9 — an old app would swallow them — cost if wrong: none
- **Task 8:** settled requests are deleted after a day on both sides — they hold phone numbers and booking codes — cost if wrong: less to look back at; the activity log keeps who did what
- **Task 9:** the website's Tables page is the counter screen itself with the counter-only parts left out, at the same /counter address — one screen to keep right; the plan allowed either — cost if wrong: staff wanting a lighter page
- **Task 9:** moving a booking out of the way is not offered on the website; Start until / Start anyway are — the design leaves moving to the counter — cost if wrong: one more step at the counter
- **Task 9:** when the PC hasn't been in touch for a minute the page says so at once instead of asking and waiting 30 s — cost if wrong: none, the PC couldn't have answered
- **Task 9:** payments.taken_from added — the cash count has to know which cash was taken on the website — cost if wrong: an unused column
- **Task 9:** cancelling a paid bill stays at the counter — it wasn't in the design's list for the website — cost if wrong: owner walks to the counter
- **Final:** a request the PC took but hasn't answered keeps that person's page waiting until the PC is back — the design asks for it, so nothing is paid twice — cost if wrong: they finish at the counter meanwhile

## Left for later

- **Final:** if the PC is unpaired in the very second someone waits for it, their page stays locked until it is reloaded
