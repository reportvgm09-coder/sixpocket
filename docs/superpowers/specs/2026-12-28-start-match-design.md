# Starting a match: booking code, members, teams and a customer screen

Status: waiting for approval. "[my call]" marks a decision the client hasn't made.

## 1. Why

Starting a table is one tap today, and a game stores one name. The client wants
the person who booked to prove it with their code, and wants to know which
members played, in which teams. Staff start tables on the counter; customers
can also start their own on a customer screen.

**Not in this change:** scores, winners, rankings, splitting a bill between
players, starting a table from the customer's own phone, a second monitor.

## 2. The steps

**Step 1: booking code.** Only when the table is booked.
- The card's **Check in** becomes **Start**. The card no longer shows the code.
- "SP-" is already there; 4 characters to type, capitals or not.
- Wrong code: "That code isn't for this table." If it belongs to another of
  today's bookings, it says which table and time. A cancelled or used code says so.
- **Skip code** is for staff only (section 4). Every skip goes in the activity
  log with who did it.
- A free table skips this step. "I have a booking code" is there for someone
  who comes early. [my call]

**Step 2: kind of match.** A small pop-up: **Members match** or **Non-members match**.
- Walk-ins also choose how long: Open, 1 h, 1½ h, 2 h, 3 h. Open is chosen
  already. A booking keeps its booked length.
- On a PS5, Non-members also choose 1 or 2 players, because the price differs.
- **Non-members match** starts the table at once. A booking's name and number go
  on the bill, as today. For a walk-in, staff can add them to the bill later.

**Step 3: players.** Members match only.
- Player 1 comes from the booking when the booker is a member. If a guest
  booked, player 1 is empty.
- 2 players: singles. **Add 2 more players** makes Team A and Team B, two each.
  3 players can't start. [my call]
- At least one player must be a member; the others can be "Guest". [my call]
- Nobody can be in twice. A member already playing on another table is allowed,
  with a note. [my call]
- PS5: 1 or 2 players, no teams; the price follows the number of players.

After that the table starts: clock, light and bill as today. Today's warnings
stay: a booking that would clash, and a no-show who arrives late.

## 3. What is kept

- Each game stores its kind of match and its players: member or guest, and team.
- One bill, in player 1's name when they're a member, else the first member's.
  Staff can change it before payment, as today. [my call]
- The game counts as one visit for every member who played. Only the person
  billed sees the bill. My account shows the others "Played: Snooker 1, 26 Dec". [my call]
- The table's card shows the players: "Arjun & Kabir v Meera & Guest".
- Staff can change the players while the game runs, from the "..." menu. [my call]
- Deleting a customer's details turns them into "Guest" in past games.

## 4. Counter and customer screen

| | Counter (staff) | Customer screen |
|---|---|---|
| Sees | Everything, as today | The six tables: free, booked or playing |
| Bills, cash, numbers, names on tables | Yes | Never |
| Booked table | Code, or tap **Skip code** | Code, or a staff PIN |
| Free table | Start | Needs a staff PIN [my call] |
| Adding a member | By name or number | By full mobile number; then only their first name shows |
| Stop a table, bills | Yes | No |

- **Where it runs:** in the club PC app, because only the PC can start tables
  once it is connected. Staff tap **Customer screen** on the counter, and that
  screen turns into it. It works without internet.
- **Getting back** needs a staff PIN. Closing or restarting the app opens the
  customer screen again if it was on, not the counter.
- **Free tables need a PIN** so nobody can start a table and walk off unseen.
- It returns to the six tables after 60 seconds without a touch.
- 5 wrong codes or PINs: it waits 1 minute and says to ask the staff.
- On the counter, a table a customer started is marked "Started by customer"
  until staff open it.

**Staff PIN:** 4 digits, one per person, no two the same. The owner sets it on the
Staff page. It is stored scrambled, never shown again, and works only on the
customer screen. No PIN set: that person can't unlock it. The counter refuses
to switch until at least one person on the PC has a PIN.

## 5. Approaches

1. **Both screens in the PC app, sharing the same steps (chosen).** Works
   offline, nothing to buy, one set of rules. Cost: with one screen, staff and
   customers take turns.
2. A tablet or the customer's phone through the website. More convenient, but
   the website can't start tables while the PC runs them, and it would stop
   working without internet.
3. A separate app on a tablet talking to the PC over Wi-Fi. The best fit for a
   busy club, but the PC app would have to accept connections from the club's
   network, which needs its own security work. Can come later.

## 6. For the builder

- New table for a game's players (session, customer or none, team, position),
  written on the PC and sent up, carrying the customer as bills do. A kind of
  match on the session. The PIN is a hash on the user, sent down.
- Starting and checking in keep their present locks and rules; players are
  saved in the same transaction.
- Update the website before the PC app.
- Tests to include: a code for another table; a skip in the log; the same member
  twice; 3 players; a guest booker; a PS5 price with 1 and 2 players; the
  customer screen refusing every counter action without a PIN; its table page never
  containing a name, number or bill; players arriving on the website after
  playing offline; an older PC app still syncing.
