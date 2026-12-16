# Local hub: decisions made while building

The calls made during the build of `docs/superpowers/plans/2026-12-16-local-hub.md`, where the plan or the design left a choice open or turned out wrong. Each says what was decided, why, and what it costs if it's wrong.

## Decisions

### Before Task 1

- when the website applies a booking from the PC, the customer is found or created by phone and only the name is taken; blocked_at and no_shows stay website-owned — the spec makes the website the owner of customer history and blocks — cost if wrong: an owner's block could be undone by a stale PC copy.

### Task 1

- CounterBoardTest compared the newest online id as $phone->id - 1, which only works for integer keys — the test now names that booking ($newestOnline) and checks the same thing — cost if wrong: none, the assertion's meaning is unchanged.

### Task 2

- added app/Hub/ReplaceWarning.php (not in the brief's file list) so IssuePairingCode and UnpairHub share one warning rule — same behaviour as the brief — costs nothing if wrong.
- the brief's throttle needs the hub before it runs; Laravel's priority sort put ThrottleRequests ahead of hub.auth (all PCs shared one key). Fixed with prependToPriorityList(before: ThrottleRequests, prepend: AuthenticateHub) and pinned by an extra test — if wrong, PCs throttle each other.
- pairing refuses on any open bill as well as a running table (spec: "running tables and bills"); a pairing code is single-use. Extra tests beyond the brief: used code, open café bill, commands, per-PC throttle.

### Task 3

- SyncRow writes by id with exists→update / else insert, not the query builder's upsert — on MySQL upsert updates whichever row matches ANY unique key (proved by a MariaDB test: a clashing booking code overwrote another booking). Pinned by 'never overwrites a different booking that shares a code' — costs one extra query per row if wrong.
- the brief's "readyClub() on both sides" became readyClub() on the website plus copyDownToHub() (SyncRow by id) — MariaDB keeps auto-increment across rolled-back tests, so seeding both sides gave different station ids; the PC only ever gets reference rows from the website by id anyway — costs nothing if wrong.
- SyncRow::apply drops columns the local schema lacks (cached column listing) so a version skew can't break a write; BookingMerge keeps updated_at from the local copy ("every other column keeps the local value").

### Task 4

- saves that change nothing, or only OMIT columns plus updated_at, record nothing (Eloquent fires `saved` even for a clean save; every "keep me signed in" login would otherwise log a users change for every club) — pinned by two extra tests — if wrong, a real change limited to those columns isn't sent, and none of them travel anyway.
- SyncRecorder::changed() logs without checking hasHub() — its callers (Tasks 5, 6) act for a paired PC — costs one stray change row if misused.

### Task 5

- outbox entries travel with the outbox table's own field names (id, table_name, row_id, op, row); Task 6 sends OutboxEntry rows as they are — costs a rename if wrong.
- HubSnapshot's booking window is the day before today's business day 00:00 to noon after the last staff-bookable date (staff_window_days counts today, so +29 days); the brief's test said "+30" — the test uses the window's real last day — costs a day of missing bookings at the far edge if wrong.
- ChangesSince sends each row once, at its FIRST place in the log, with its current state (keeps parents before children); at most 500 log entries per check-in, the rest next time; op is decided by whether the row exists now — costs a re-fetch if wrong.
- a recoded booking the PC sends again (before taking the new code) is reported in `recoded` again with the stored code, not recoded twice; BookingMerge::differs compares only status, station and times.
- ApplyPush also refuses tables outside UP, deletes outside bills/bill_lines, and rows whose stored copy belongs to another club; a database error on a row becomes RefusedRow for that entry (sync stops there, as the spec says) — costs a stopped sync on a bug, which is the intent.
- CreateBooking refuses an id or request token that belongs to another club's booking ("Please try again.") — a PC must not fetch another club's booking by guessing its id.

### Task 6

- config keys renamed to the plan's names: hub.offline_after_seconds (15) and hub.pause_after_seconds (60); Task 2 had named them offline_banner_seconds / website_pause_seconds.
- the PC's own version is config('sixpocket.hub.app_version') = env NATIVEPHP_APP_VERSION (default 1.0.0) — Task 10 sets it from the build.
- HttpHubTransport waits answer_timeout_seconds (5) only for POST api/hub/bookings; snapshot and sync get 30 s (a 100-entry batch or a full snapshot can take longer than a phone booking's wait) — costs a slower "offline" verdict on a hung sync if wrong.
- the snapshot also carries `window` {from, until} so the PC drops bookings by the website's window, not its own clock.
- SyncRecorder::resend() records a merged booking even though the reloaded model is clean (saved() skips clean saves since Task 4).
- a 401 of either kind (replaced or unauthorized) marks the PC replaced; any other 4xx than 401/426 sets `stopped`; a refused cycle still counts as a contact (online).
- Club::current() on the PC returns the paired club (hub_settings club_id), falling back to the slug before pairing.
- EnsureHubReady runs before the sign-in check (priority list), so an unpaired PC goes straight to /setup; /setup always redirects back to itself with errors (no "back" page exists on first run).
- hub-prune refuses to run on the website; it deletes paid bills (never open ones) with their sessions, segments, lines and payments only when none of them is waiting in the outbox, ended blocks and activity older than 90 days, bookings ending before the previous business day that no kept session points to, and customers with no booking left.
- the full refresh keeps a reference row the website deleted when a kept floor record still points to it (FK error → kept).

### Task 7

- Task 3's customers.no_shows column (0 on the website) shadowed the website's live count in CounterBoard (`no_shows ?? count`), so the booking sheet showed 0 — renamed the withCount alias to no_show_count and added CounterBoard::noShows() (PC reads the column, website counts) — cost if wrong: none; pinned by "counts no-shows itself on the website".
- "Back online" toast only when backOnlineAt is within the last 60 s and not yet seen by this counter — a counter opened an hour later shouldn't announce an old return — cost if wrong: staff miss a toast; the dot still says Online.
- offline banner with no lastContactAt at all drops the "since {time}" parts — there is no time to show — cost if wrong: wording only.
- brief's assertDontSee('Online') can't hold because the banner itself says "Online bookings…" — tests check the dot's markup instead — cost if wrong: none.
- "Update needed" banner copy: "Update needed. Install the new counter app so the website can take this PC’s changes. The counter still works." (brief gave only the heading) — cost if wrong: wording only.

### Task 8

- Review Focus 4's exact times (book 00:30 at now 00:30) can't work: a start must be in the future, the shortest booking is 60 min and the seeded night closes at 1 AM — the test sets Thursday's closing to 2 AM, now 00:10, booking 00:30 with date 2026-12-10 — cost if wrong: none; same rule tested.
- made_offline is carried as BookingRequest::$madeOffline into CreateBooking rather than set by a second save — one save, one outbox entry — cost if wrong: none.
- non-422 refusals from the booking endpoint (401 replaced, 403, 426) become BookingException('refused', "The website didn't take this booking: {message}. Call the developer.") and are never saved offline — a refusal is an answer, not an outage — cost if wrong: staff must retry once the problem is fixed.
- MarkNoShows updates with the query builder, which skips model events, so on the PC no-shows never reached the outbox — it now calls SyncRecorder::resend after each mark — cost if wrong: none; pinned by "marks no-shows for its own club on the PC".
- an offline block on a closed day is capped at the end of the business day (midnight) — no closing time exists and nobody can book that day — cost if wrong: staff re-block after midnight.
- a clash is only flagged on a live booking (booked/checked_in) against another live one; touching times (21:00–22:00 and 22:00–23:00) are not a clash — cost if wrong: none.
- the card shows the flag for the table's next booking above every state (free, booked, playing) as a button that opens that booking's sheet, where "Move to another table" lives — cost if wrong: layout only.
- LockingTest (MariaDB-only, always skipped on SQLite) inserted a raw booking without an id after Task 1's ULID change — added the id; this is a Task 1 id-type edit found late — cost if wrong: none; MariaDB run of Hub, Sync and Booking 143/143.

### Task 9

- TodayPause::active compares caught_up_at strictly older than 60 s (59 s → not paused, 61 s → paused) and a never-caught-up PC pauses — matches "null or older than" — cost if wrong: one second either way.
- "Paused" stations on the live map are every active station, blocked ones included (the website's view of blocks may be stale); owner-switched-off stations stay 'off' — cost if wrong: a blocked table shows "Call to check" instead of "Not available" for the outage.
- besides the brief's topbar label, the hero pill reads "Live view paused · call to check", the free counts on the filters hide, and the sheet's table caption reads "Live view paused · call to check" instead of guessing "Lights off" — none of these were named; all would otherwise show 0 free or claim the lights are off — cost if wrong: wording only.
- the website counter for a club with a PC renders the message on every refresh (a stale open counter turns into it within 5 s) and refuses every action with the same sentence as an error toast — actions there would never reach the PC — cost if wrong: none.
- the Today chip stays selected by default while paused, showing the message, rather than jumping to tomorrow — a customer who wants to play now learns why; tomorrow is one tap — cost if wrong: one extra tap.
- the booking page shows "Call the club to cancel today's booking." only where the Cancel button would have shown (booked, not started) — cost if wrong: none.
- RecordingTest's giveClubAPc (written in Task 4) now sets caught_up_at = now(): its online booking for today was correctly refused by the pause — cost if wrong: none; the test's subject is the change log.

### Task 10

- NativePHP's _native/api routes answer on the website when the app isn't running natively — added CloseNativeRoutes (403 unless nativephp-internal.running), prepended globally — cost if wrong: none for the PC (it runs natively); the website loses nothing.
- LocalAppKey only sets app.key when it is blank — a packaged .env never carries one, so this is the first-run path; a dev .env key wins — cost if wrong: a stray key in a packaged .env would be used instead of the per-PC key.
- NativeSecretBox throws RuntimeException when the keychain returns null — a silent empty token would look like "unpaired" and send the PC to /setup — cost if wrong: a keychain hiccup stops sync with a visible error instead of re-pairing.
- SQLite tuning on the hub also sets busy_timeout 5000 and WAL, and purges only resolved connections with no open transaction — the sync child process and the web server write the same file — cost if wrong: none known; WAL is skipped for :memory:.
- untagged builds keep version 1.0.0 from .env.desktop.example; tags set it from the tag — the updater only follows tagged releases — cost if wrong: test installers all say 1.0.0.
- /hub/open is throttled 30/min and limited to https on wa.me, api.whatsapp.com, maps.google.com, www.google.com and the website's host — the kiosk window must not become a browser — cost if wrong: a link to another host on a counter page won't open; add it to the list.
- added the csrf-token meta to the staff layout for the counter.js POSTs; "Close app" asks for confirmation — cost if wrong: one extra tap for the owner.
- config/nativephp.php cleanup_exclude_files adds docs, tests, .github and the env examples so they don't ship in the installer — cost if wrong: none.
- the setup guide's pairing step follows the code (4+4 code, refusal + --force when the old PC is live or has pending changes, PC refuses while the website counter is busy), which the plan's outline only sketched.

### Task 11

- the script runs and stops the PC's sync loop itself, and takes SITE_DB/PC_DB to run hub-pair and the loop against the right databases — the plan's step 5 needs the script to stop the loop; a loop the user starts can't be stopped by it — cost if wrong: none; the README's manual step 4 is for people.
- servers run with `artisan serve --no-reload` — without it artisan serve re-reads .env and drops SIXPOCKET_MODE/DB_DATABASE given on the command line, so both servers would be the website — documented in the README.
- step 4's "the booking sheet for that day shows the slot as taken" is checked on the PC's phone-booking sheet (the counter has no taken-slot view): the time was offered before the booking and isn't after — cost if wrong: none.
- the run was at 00:05 IST, after the last bookable start (closing 1 AM), so the throwaway website database had closing moved to 5 AM before pairing; the README says to do this late at night — cost if wrong: none; production hours untouched.
- extra checks beyond the plan — tomorrow stays bookable during the pause, /api/live is paused, the dot says Offline, no console errors on either side.

### Final

- the Windows run built the installer under nativephp/electron/dist, not dist/ — fixed the artifact path and the installer's name in the setup guide — cost if wrong: none.

## Bugs found and fixed after the tasks

- Task 11: "Back online." toast shown by a counter opened within 60 s of a reconnect while offline again (seen in the e2e screenshot) — HubStatus back_online only while online — test "doesn't say Back online when the internet has dropped again" RED→GREEN, suite 386/387 (1 skipped). e2e rerun on fresh databases: all ok.
- Final: setup accepted an http:// website, sending the pairing code, token and staff password hashes unencrypted — https required except 127.0.0.1/localhost/[::1] — test "only pairs over https, apart from a website on this machine" RED→GREEN, suite 387/388 (1 skipped).

## Left for later

- with changes waiting, the sync loop retries every second while the website answers "Update needed" or can't be reached (each try waits up to 5 s to connect) — harmless but chatty; could back off.
- nativephp/desktop is a normal dependency, so it is installed on Hostinger too (its routes are closed there); could move to a desktop-only install.
- Task 1 changed id types inside two earlier migrations (bills, bookings) — fine before launch, but any local database made before this step needs migrate:fresh.
- the counter's top bar shows the calendar date (Thu 17 Dec) after midnight while the night still belongs to Wed 16 Dec's bookings.
