# Start and close a match: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Staff start a table with the booking code, the kind of match and the players, and close it by choosing who pays or splitting, from the counter or the website.

**Architecture:** Players are rows on the game; a split keeps the first bill as a record and makes one open bill per payer. Every counter action gets a name in one registry. The counter runs it directly; the website, when the club has a PC, sends it as a request that the PC runs and answers inside its normal sync.

**Tech Stack:** Laravel 13, Livewire 4, Filament 5, Pest 4, NativePHP desktop. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-28-start-match-design.md`

## Global Constraints

- Money in integer paise. Bill totals in whole rupees. Times Asia/Kolkata.
- A guest's share never goes on an account. A member can owe up to `clubs.credit_limit_paise`.
- 2 players = singles, 4 = teams A and B, never 3. PS5: 1 or 2, no teams. At least one member, nobody twice.
- Invoice numbers come only from the place that runs the counter (the PC when there is one).
- Actions throw `CounterException` with plain words; everything that changes money is logged with `Activity::record`.
- Deploy the website first, then the PC app straight after. The PC app becomes version 1.1.0.
- Every task: failing test, watch it fail, implement, pass, whole suite, one commit, push.

## Review Focus

- Two people split or pay the same bill at the same moment: one wins, the other reads why (Tasks 4, 8).
- A split with a discount, an uneven total and an item given to one player: shares add up to the rupee (Task 4).
- The internet drops after the PC took the money but before the website heard: no second payment (Task 8).
- A player's membership ends, or their details are deleted, while the game runs: they pay now, as "Guest" if deleted (Tasks 4, 7).
- The PC still has the old app: website buttons are off and say to update it (Task 9).

---

### Task 1: Players and kind of match

**Files:** Create migration `add_match_to_play_sessions` (+ table `session_players`), `app/Models/SessionPlayer.php`, `app/Counter/MatchPlayers.php`. Modify `PlaySession`, `SyncTables` (UP, CUSTOMER_LINKED), `ApplyPush` (DELETABLE). Test `tests/Feature/Counter/MatchPlayersTest.php`, `tests/Feature/Hub/MatchSyncTest.php`.

**Interfaces, produces:**
- `play_sessions.match` nullable `members|non_members`; `session_players`: ulid id, club_id, play_session_id, position 1-4, team `A|B|null`, customer_id nullable (null = guest).
- `MatchPlayers::set(PlaySession, list<?int> $customerIds, User): void` (null = guest; replaces the players; logs `session.players`).
- `PlaySession::players()`, `PlaySession::playersLabel(): string` ("Meera v Ravi", "Arjun & Rohan v Priya & Guest", "Non-members").

- [ ] Tests: 2 players have no team, 4 get A, A, B, B; refused with 3, 5, all guests, the same member twice, a non-member customer, a table of another club; PS5 takes 1 or 2 and sets the price mode; a member playing elsewhere is allowed; changing players mid-game; rows reach the website with the right customer; a deleted customer reads "Guest".
- [ ] Implement, pass, commit "Match: players and kind of match".

### Task 2: Booking code and starting

**Files:** Create `app/Counter/BookingCodeCheck.php`, `app/Counter/StartMatch.php`. Modify `StartSession`, `CheckInBooking`. Test `tests/Feature/Counter/{BookingCodeCheckTest,StartMatchTest}.php`.

**Interfaces, produces:**
- `BookingCodeCheck::find(Station, string $typed, CarbonInterface $now): Booking`. Takes `ab12`, `SP-AB12`, `sp ab12`. Errors: "That code isn't right.", "That code is for Snooker 1 at 9:00 PM.", "That booking was cancelled."
- `StartMatch::handle(Station, User, MatchStart $start): PlaySession`, where `MatchStart` holds `?string bookingId, ?string code, bool codeSkipped, string match, list<?int> players, ?PlayerMode mode, ?int minutes, ?string name, ?string phone, bool allowClash, ?CarbonInterface at`.

- [ ] Tests: a booked table needs its code or a skip; a skip is logged with the user and `counter` or `website`; another table's code is refused with its table and time; no code on a free table, and a code there starts that booking early; the booking keeps its length; non-members starts with the booking's name and number on the bill; members with no players is refused; the clash warning still works; `at` starts the clock at the moment pressed; two starts at once make one game.
- [ ] Implement in one transaction over the existing `StartSession`/`CheckInBooking`, pass, commit "Match: booking code and start".

### Task 3: Every member can owe

**Files:** Modify `Customer::hasCredit` (now an open membership with a mobile number), `PayBill`, `SetMembership` (drops `$credit`), `ViewCustomer`, `CustomerResource`, `customer-sheet.blade.php`. Test: change the credit and membership tests.

- [ ] Tests: a new member can put a bill on account at once; the limit still holds; a guest and an ended member can't; the switch, column and filter are gone from the owner pages; an old PC still sending `credit` is accepted.
- [ ] Implement (the `credit` column stays, unused, so an old PC can still sync), pass, commit "Credit: every member has an account".

### Task 4: Who pays and splitting

**Files:** Create migration `add_split_to_bills` (`split_from_id` nullable ulid; new status `split`), `app/Billing/SplitMath.php`, `app/Counter/{ChooseWhoPays,UndoSplit}.php`. Modify `Bill`, bill lists and reports that must skip `split`. Test `tests/Unit/SplitMathTest.php`, `tests/Feature/Counter/WhoPaysTest.php`, `tests/Feature/Hub/SplitSyncTest.php`.

**Interfaces, produces:**
- `SplitMath::shares(list<array{amount_paise,rate_bp,payer:?int}> $lines, int $discountPaise, int $payers): list<array{lines: array<int,int>, discount_paise: int, total_paise: int}>`.
- `ChooseWhoPays::handle(Bill, list<Payer> $payers, array<string,int> $lineFor, int $shownTotal, User): list<Bill>`; `Payer` = session player id + `bool onAccount`. One payer: the bill is put in their name, no split.
- `UndoSplit::handle(Bill, User): Bill`.

`SplitMath`, exactly: each payer's ideal share is their own items plus an equal part of the rest, less discount in proportion. Round each down to a rupee and give leftover rupees one each from the first payer. The bill's round-off goes to the first payer. Discount is spread in proportion to the shares. Each shared line is spread in proportion to what each payer still has to cover, rounded down, and leftover paise are placed line by line, payer by payer. If someone's own items come to more than their share, refuse: "Share the café items instead."

- [ ] Unit tests: ₹300 by 4 = 75 each; ₹350 by 4 = 88, 88, 87, 87; an item for one player; 10% discount; ₹0; 500 random bills where every line, the discount and the total add up exactly and each `BillMath` total equals its share.
- [ ] Feature tests: 4 bills with own names and invoice numbers; members' shares go on their accounts, the guest's stays open; `onAccount` false stays open; a guest with `onAccount` refused; a share over the limit stays open; a member who ended mid-game pays now; two ticked = losers pay; a wrong `shownTotal` or a second split refused; undo restores the first bill until a share is paid or on account; the first bill counts in no report, visit or open list; takings equal the unsplit bill; café items not yet sent can still go to the kitchen; everything syncs.
- [ ] Also run the two-at-once tests on MariaDB. Commit "Bills: who pays and split".

### Task 5: Counter: start screens

**Files:** Create `resources/views/livewire/counter/{code,match,players}-sheet.blade.php`, `app/Livewire/Concerns/StartsMatches.php`. Modify `Counter.php`, `card`, `bookings`, `booking-sheet`, `counter.css`; remove `start-sheet`. Test `tests/Feature/Counter/StartScreensTest.php`; update the old start and check-in tests.

- [ ] Tests: Start on a booked card opens the code, on a free one the kind of match; Skip code; Non-members starts at once; player 1 filled from a member's booking, empty for a guest's; search by name or number; "Playing on Snooker 1 now" note; Add 2 more makes teams; PS5; the card says "needs code" and shows the players; no code printed on the counter except right after staff make a phone booking; "Change players" in the game's menu.
- [ ] Implement to match the mockups, pass, commit "Counter: start a match".

### Task 6: Counter: closing screens

**Files:** Create `resources/views/livewire/counter/who-pays-sheet.blade.php`, `split-sheet.blade.php`, `app/Livewire/Concerns/ClosesMatches.php`. Modify `Counter.php`, `bill-sheet`, `open-bills`, `counter.css`. Test `tests/Feature/Counter/CloseScreensTest.php`.

- [ ] Tests: Stop & bill opens "Who pays?" for a members match and the bill for a non-members match; all ticked, live shares as ticks change; "On account" / "Pays now" per member, no choice for a guest; giving an item to a player; "Two still to pay" with Cash, UPI, Card per person; "To pay now" in Open bills; reopening an unfinished one from Open bills; undo; a booker who is a member gets "Put on Dev's account" first; each bill prints.
- [ ] Implement to match the mockups, pass, commit "Counter: who pays and split".

### Task 7: Players' history

**Files:** Modify `app/Credit/Customers.php`, `ViewCustomer`, `site/member/account.blade.php`, `AccountController`, `RemoveCustomerDetails`, `site/privacy.blade.php`. Test: their existing test files.

- [ ] Tests: a game counts as one visit for every member who played, and not twice for the one billed; My account lists games played with the date and table but only the member's own bills, and never another player's number; deleted details leave "Guest"; the privacy page says the club records who played.
- [ ] Implement, pass, commit "Members: games played".

### Task 8: Requests from the website to the PC

**Files:** Create migration `create_counter_requests_table`, `app/Counter/Actions.php`, `app/Hub/{CounterRequests,RunRequests}.php`, `app/Models/CounterRequest.php`. Modify `SyncController`, `SyncCycle`, `SyncCommand`, `config/sixpocket.php`, the `hub` rate limit (120 to 300 a minute). Test `tests/Feature/Hub/CounterRequestsTest.php`.

**Interfaces, produces:**
- `Actions::run(string $name, array $input, User, CarbonInterface $at, string $from): array` with `start, stop, who_pays, undo_split, add_item, remove_item, discount, clear_discount, customer, pay, players`. Anything else is refused.
- Website: `CounterRequests::ask(Club, User, string $name, array $input): CounterRequest`; `status` `waiting|taken|done|refused|expired`; `error`, `result`.
- The sync answer gains `requests` and `fast`; the sync body gains `answers`. The PC keeps each id and answer for a day.

- [ ] Tests: asked, run and answered in one PC cycle, with the changed rows on the website before the answer; runs as the person who asked; the PC checks again that they still work there and refuses if not; the same id runs once even if the answer is lost, and the answer is sent again; not taken in 30 s expires and never runs later; taken but unanswered stays "Waiting for the club PC"; the clock uses the moment pressed, not before the last game ended and never in the future; `pay` needs the total seen ("The bill is now ₹240."); another club's PC gets nothing; the PC looks every second while `fast` and every 5 s otherwise.
- [ ] Implement, pass, commit "Club PC: actions from the website".

### Task 9: Tables on the website

**Files:** Modify `Counter.php` (every action goes through `Actions`, directly or by request), `counter.blade.php`, sheets, the staff layout, Filament Home and navigation, `config/{sixpocket,nativephp}.php` (1.1.0). Test `tests/Feature/Counter/WebsiteTablesTest.php`, `tests/Feature/Admin/HomeTest.php`.

- [ ] Tests: staff and the owner can start, skip a code, stop, choose who pays, split, edit the bill and take payment; the button waits and can't be pressed twice; the PC's refusal is shown as it is; "The club PC isn't answering. Do it at the counter."; printing, kitchen slips, cash count, pay-outs, move and block aren't offered; cash taken here is in the cash count with the person's name; a club with no PC has the whole counter; an app older than 1.1.0 turns the buttons off with "Update the club PC app first."; customers and signed-out visitors get nothing; Home shows a Tables button and Start on each table.
- [ ] Implement, pass, commit "Website: tables".

### Task 10: Check it all in a browser

**Files:** Create `tests/Browser/match-flow.mjs`. Modify `README.md`, `docs/club-pc-setup.md`, `DemoSeeder`, the other browser flows that start or close a table.

- [ ] Website and PC side by side: book as a member; start by code at the PC; teams of 4 with a guest; stop; split; three shares on accounts, the guest pays cash; the member sees the share on My account; start, stop and pay another table from the website at phone width; no console errors, nothing wider than 360 px.
- [ ] All other browser flows, the whole suite on SQLite and MariaDB, the Windows build. Commit "Match: browser check and guides"; then review the whole change.
