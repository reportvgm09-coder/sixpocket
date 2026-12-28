# Starting a match: booking code, members and teams

Status: approved 28 December 2026. "[my call]" marks a decision the client hasn't made.

## 1. Why

Starting a table is one tap today, and a game stores one name. The client wants
the person who booked to prove it with their code, and wants to know which
members played, in which teams. A table can be started from three places only:
the counter, a staff login on the website, and the owner's login on the website.
Staff and the owner can also stop it, bill it and take payment from the website.
Customers never start a table.

**Not in this change:** scores, winners, rankings, any screen for customers to start a table.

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
- While the game runs there is one open bill. Who it belongs to is decided when
  the table is closed (section 4).
- The game counts as one visit for every member who played. Each person
  sees only their own bill. My account shows the others "Played: Snooker 1, 26 Dec". [my call]
- The table's card shows the players: "Arjun & Kabir v Meera & Guest".
- Staff can change the players while the game runs, from the "..." menu. [my call]
- Deleting a customer's details turns them into "Guest" in past games.

## 4. Closing the table

**Stop & bill** stops the clock and frees the table at once. What follows depends
on the kind of match.

**Members match: "Who pays?"** The players are listed, all ticked.
- One ticked: that player gets the whole bill.
- All ticked: split equally, a bill for each player. In a team match that is 4 bills.
- Two or three ticked: split between those, for "losers pay". [my call]
- A café item can be given to one player; the rest is shared. [my call]
- Shares are in whole rupees, like every bill, and always add up to the full bill.
  Leftover rupees go one each from the first player down (₹350 by 4: 88, 88, 87, 87).

**Then each share:**

| Who | What happens |
|---|---|
| Member | Goes on their account. Staff can tap it to "Pays now" first, for cash, UPI or card. |
| Member whose share would pass the club's limit | Pays now |
| Guest | Pays now. Never goes on an account. |

- The screen lists who still has to pay, and staff take each payment there.
  Until then that person's bill stays in **Open bills**, marked "To pay now".
- Each bill has its own GST bill number and can be printed or sent on WhatsApp.
  A member sees theirs in My account.

**Non-members match:** the bill goes to the person who booked, with their name and
number on it. If they are a member, it goes on their account unless
staff take a payment; otherwise they pay now. A walk-in with no booking pays now. No "Who
pays?" question.

**Undoing a split:** staff can go back to "Who pays?" until the first share is
paid or put on an account. After that the owner cancels a bill, as today. [my call]

**Every member has an account.** [decided by the user, 28 December] The "Can play
on credit" switch goes away: any member can owe up to the club's limit, which the
owner sets in Booking rules. Ending a membership stops new credit, as today.
Staff can add members, so staff can now let someone owe up to the limit.

## 5. The three places

| | Counter (club PC) | Staff login, website | Owner login, website |
|---|---|---|---|
| Start a table, all three steps | Yes | Yes | Yes |
| Skip the code (logged) | Yes | Yes | Yes |
| Stop the clock, choose who pays or split | Yes | Yes | Yes |
| Bill: add or remove café items, discount, change the customer | Yes | Yes | Yes |
| Payment: cash, UPI, card, credit, split | Yes | Yes | Yes |
| Send the bill on WhatsApp | Yes | Yes | Yes |
| Print, kitchen slips, cash count, pay-outs, move or block a table | Yes | No [my call] | No [my call] |
| Needs internet | No | Yes | Yes |

Discounts, credit and cancelling keep today's rules about who may do what.

**Today** the website's counter is switched off while a club PC is connected,
because two places changing the same tables would disagree. So:

- Staff and the owner get a **Tables** page on the website: the six tables,
  live, with **Start** or **Stop & bill**, and the open bills. The owner also
  reaches it from Home in the owner pages.
- Every button there sends a request to the club PC. The PC checks it against
  what is really happening, does it, and answers.
- **Speed:** the PC looks for requests every 5 seconds today. While someone has
  the Tables page open, it looks every second, so an answer takes 1 to 2 seconds.
- The clock starts and stops when the button was pressed, if the PC gets the
  request within 30 seconds. The customer doesn't pay for the wait.
- Café items added on the website show at the counter as "not sent to the
  kitchen". Staff there send the slip, as today.
- The activity log says who did it and from which of the three places.
- A club without a PC keeps the whole counter on the website, as now, with the
  new steps.

**When two people act at once, or the internet drops**

| What happens | What they see |
|---|---|
| The table was already started at the counter | "Pool 2 is already playing." |
| The bill changed before payment was pressed | "The bill is now ₹430. Check it again." Nothing is paid. |
| The bill was already paid | "This bill is already paid", with how and by whom. |
| The PC never picked the request up in 30 seconds | It is dropped and can't happen later. "The club PC isn't answering. Do it at the counter." |
| The PC picked it up, but its answer is lost | "Waiting for the club PC." The page won't let them press again, so nothing is paid twice. It clears when the PC is back. |

**Cash taken from the website** counts as cash in the club's drawer, so it must
be put there. The cash count lists it as "taken on the website by" with the name. [my call]
Bill numbers still come from the PC only, so they stay in one unbroken run.

## 6. Approaches

1. **The website asks the club PC (chosen).** One place decides, so a table can't
   be started twice or a bill paid twice, bill numbers stay in order, and the
   counter keeps working without internet. Cost: a second or two, and the PC
   has to be on.
2. The website does it by itself and tells the PC. Instant, but both could take
   payment for one bill or give two bills the same number.
3. Only the counter. Simplest, but not what the client wants.

## 7. For the builder

- New table for a game's players (session, customer or none, team, position),
  written on the PC and sent up, carrying the customer as bills do. A kind of
  match on the session.
- Requests (who, what, details, state: waiting, picked up, done, refused) live
  on the website and go out through the PC's sync, each picked up once. The PC
  remembers the ids it has done and repeats the same answer for a repeated id.
- The PC runs them through the counter's present actions, as the person who
  asked, so every rule, lock and refusal is the same. It checks again that the
  person is still active and still has that role.
- A split makes one bill per payer in one transaction, sharing each line. The
  totals add up to the unsplit bill exactly. GST is worked out on each bill, so its
  sum can differ from the unsplit bill's by a few paise.
- Payment sends the total the person saw; the PC refuses when it differs.
- Update the website before the PC app. With an older app on the PC, the
  website's buttons stay off and say to update it.
- Tests to include: a code for another table; a skip in the log; the same member
  twice; 3 players; a guest booker; a PS5 price with 1 and 2 players; two people
  starting one table at once; a payment sent twice; a payment after the bill
  changed; a split whose shares don't divide evenly; a guest's share refused on an
  account; a share over the club's limit; a split sent twice; credit over the club's limit from the website; a request picked up
  too late; an answer that gets lost; a customer, a member or a switched-off
  staff login refused; players arriving on the website after playing offline;
  an older PC app still syncing.
