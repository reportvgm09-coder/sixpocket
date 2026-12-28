# Starting a match: booking code, members and teams

Status: waiting for approval. "[my call]" marks a decision the client hasn't made.

## 1. Why

Starting a table is one tap today, and a game stores one name. The client wants
the person who booked to prove it with their code, and wants to know which
members played, in which teams. A table can be started from three places only:
the counter, a staff login on the website, and the owner's login on the website.
Customers never start a table.

**Not in this change:** scores, winners, rankings, splitting a bill between
players, any screen for customers to start a table.

## 2. The steps

**Step 1: booking code.** Only when the table is booked.
- The card's **Check in** becomes **Start**. The card no longer shows the code.
- "SP-" is already there; 4 characters to type, capitals or not.
- Wrong code: "That code isn't for this table." If it belongs to another of
  today's bookings, it says which table and time. A cancelled or used code says so.
- **Skip code** is there because only staff and the owner can open these screens.
  Every skip goes in the activity log with who did it and from where.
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

## 4. The three places

| | Counter (club PC) | Staff login, website | Owner login, website |
|---|---|---|---|
| Start a table, all three steps | Yes | Yes | Yes |
| Skip the code | Yes, logged | Yes, logged | Yes, logged |
| Stop, bill, take payment | Yes | At the counter [my call] | At the counter [my call] |
| Needs internet | No | Yes | Yes |

**Today** the website's counter is switched off while a club PC is connected,
because two places changing the same tables would disagree. So:

- Staff and the owner get a **Tables** page on the website: the six tables,
  live, with **Start** on the free and booked ones. The owner also reaches it
  from Home in the owner pages.
- Pressing **Start** sends the request to the club PC. The PC checks it against
  what is really happening at the club, starts the table and its light, and
  answers. It normally takes about 5 seconds; the page shows "Starting...".
- The clock starts when the PC starts the table, not when the button is pressed.
- If someone at the counter was faster: "Pool 2 is already playing."
- If the PC doesn't answer in 30 seconds, the request is dropped and can't start
  the table later: "The club PC isn't answering. Start it at the counter."
- The activity log says who started the table and from which of the three places.
- A club without a PC keeps the whole counter on the website, as now, with the
  new steps.

Stopping and payment stay at the counter because that is where the customer
pays, the cash drawer is and bills are numbered.

## 5. Approaches

1. **The website asks the club PC (chosen).** One place decides, so a table can't
   be started twice, and the counter keeps working without internet. Cost: about
   5 seconds, and it needs the PC to be on.
2. The website starts tables by itself and tells the PC. Instant, but both could
   start the same table, and the lights and clock would lag or disagree.
3. Only the counter starts tables. Simplest, but not what the client wants.

## 6. For the builder

- New table for a game's players (session, customer or none, team, position),
  written on the PC and sent up, carrying the customer as bills do. A kind of
  match on the session.
- Start requests live on the website and are handed out in the PC's normal sync,
  once. The request's id becomes the session's id, so a lost answer can't
  start a table twice.
- Starting and checking in keep their present locks and rules; players are
  saved in the same transaction.
- Update the website before the PC app. With an older app on the PC, the
  website's Start stays off and says to update it.
- Tests to include: a code for another table; a skip in the log; the same member
  twice; 3 players; a guest booker; a PS5 price with 1 and 2 players; two people
  starting one table at once; a request the PC picks up too late; an answer
  that gets lost; a customer or member login refused; players arriving on the
  website after playing offline; an older PC app still syncing.
