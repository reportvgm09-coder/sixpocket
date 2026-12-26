# Lights and TVs (step 6): design

Date: 2026-12-26. Status: waiting for approval. Hardware chosen in
conversation: the client's own ESP8266 relay boards.

## 1. Intent

A table's lamp, or a PS5 bay's TV, comes on when staff press **Start** and goes
off when they stop the clock, with or without internet. A lit table is then a
table on a bill.

**Goals**

- The lamp follows the session within about 2 seconds.
- The counter never waits for a board, and billing never depends on one.
- After a power cut or a restart everything returns to what the counter says.

**Not goals:** switching the PS5 itself (cutting its power can damage its data),
dimming, energy metering, control from the website, cutting a game off when its
time ends.

**What would make this a failure:** a lamp going off in the middle of a frame,
or the club unable to play because a board, the PC or the Wi-Fi is down.

## 2. The board

A NodeMCU (ESP8266) on a 4-relay board from easyelectronics.in, powered by 5 V
DC. Read from the photo:

The client has two of these: one for the tables, one for the TVs.

| Relay | NodeMCU pin | GPIO | Tables board | TV board |
|---|---|---|---|---|
| 1 | D1 | 5 | Snooker 1 | PS5 1 TV |
| 2 | D4 | 2 | Pool 2 | empty |
| 3 | D5 | 14 | Snooker 2 | PS5 2 TV |
| 4 | D6 | 12 | Pool 1 | empty |

GPIO 2 must be high while an ESP8266 starts, so relay 2 may switch on by itself
for a moment when its board gets power. On a lamp that is a harmless blink, so
the tables board uses it. The TV board leaves it empty. Which station is on which
relay is a setting, so the electrician can choose differently.

The relays are marked 7 A at 250 V AC. The electrician checks each lamp's load
against that, including the surge when it switches on.

## 3. Approaches

| Way | Trade-off | |
|---|---|---|
| Put Tasmota on the boards; the PC calls them over the club's network | Free, widely used relay software with Wi-Fi setup, a password and "remember the last state" built in. Nothing to run on the PC but our own app. Each board needs a fixed address. | **Chosen [my call]** |
| Tasmota or our own program, with an MQTT message server on the PC (as in the diagram) | Suits dozens of devices. For two boards it adds a server to install, secure and keep running on Windows. | Rejected; the boards can move to it later without new hardware |
| Write our own program for the boards | Full control, but we would own Wi-Fi recovery, updates and faults on hardware that can't be tested here. | Rejected |

## 4. How it behaves

- **On:** a session is running on the station. This covers walk-ins, booking
  check-ins, and either end of a move.
- **Off:** no session is running. It goes off when the clock is stopped, not
  when the bill is paid.
- **Time over:** the lamp stays on; the counter already shows "over since".
- **Light on by hand:** a free or blocked table has a **Light on** button, for
  cleaning or a repair. It goes off by itself after 15 minutes, or on **Light
  off**, and is written to the activity log with who did it. Starting a session
  takes over from it.
- **A board that doesn't answer:** play and billing carry on. After about 20
  seconds the counter shows "Snooker 1's light isn't answering", and the lamp is
  set right when the board returns.
- **Someone switches a relay another way** (the board's own page): it is set
  back within about 15 seconds.
- **Power cut:** boards return to their last state at once, then the PC corrects
  them.
- **PC off or restarting:** lamps stay as they are.
- **A table with no relay assigned** works as it does today.

The website's map is unchanged: it shows sessions, not relays.

## 5. How it works

A second background process on the PC, beside the sync, runs for as long as the
app does. Every second it works out which stations should be on. It sends a
command when that differs from what a board last reported, and reads every board
back every 15 seconds. The counter only reads the last known result, so a slow
board can't slow a sale. Each call gives up after 3 seconds.

Commands are Tasmota's web requests (`/cm?cmnd=Power1 ON`), one relay at a time,
always ON or OFF and never "toggle", so repeating one is harmless. Not answering
and an answer that isn't the expected state both count as failures.

## 6. Setting it up

A **Lights** button on the PC's counter opens a sheet:

- **Boards:** name, address on the club's network, and password. Only private
  network addresses are accepted.
- **Stations:** which board and relay each one uses. A relay can serve one
  station. Relay 2 carries a note about the blink at power-up.
- **Test:** switches that relay on for 3 seconds, to find which lamp it is. Not
  offered while its table is playing.

Only the owner's login can change boards and stations. Staff see the state and
use **Light on**.

Setup of a board (in the club PC guide): install Tasmota over USB from a
browser, join the club's Wi-Fi, apply the pin settings above, set a password,
set "keep last state after power-up", and reserve its address in the router.

## 7. Data

On the PC only, never synced:

- `light_boards`: name, address, password (sealed the way the PC's website token
  is), last answered, last error.
- `light_channels`: station (one each), board, relay, last reported state, light
  on by hand until.

## 8. Safety, for the client

- A licensed electrician does all mains wiring, in a closed box, off the floor.
- Each lamp gets a **bypass switch**, so the club can play if a board fails.
  Keep it in the locked box: a lamp on bypass is not tied to a bill.
- Wire the TV's socket only, not the PS5's.
- Some TVs stay on standby when their power returns. Test one before wiring both.
- Boards go on the club's private Wi-Fi, not the one customers use. Tasmota's
  password travels unencrypted inside that network.

## 9. Constraints

- No board can be tried where this is built. Tests use a stand-in that answers
  as Tasmota's documentation says; a real board is checked at the club.
- Whether a relay is on when its pin is high is assumed from the board's design.
  If a relay works backwards, that is a setting on the board, not in the app.

## 10. Left to the builder

Layout, wording of small messages, and the exact Tasmota settings text.
