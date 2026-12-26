# Lights and TVs: decisions made while building

| Decision | Why | Cost if wrong |
|---|---|---|
| Each board is asked for its state every 10 seconds, not 15. | A silent neighbour could push a healthy board past the 20-second warning. | A few more tiny requests. |
| Every request names the board's own page as its referrer. | Tasmota's `SetOption128` checks this by default. | None. |
| A new board warns only after 20 silent seconds. | Otherwise every new board flashes a warning. | None. |
| TVs get a bypass switch too, and the same warning text. | A dead TV board would otherwise stop PS5 play. | Two more switches. |
| **Light on** is also offered on a table that is booked but not yet started. | It is still unoccupied, and often being cleaned. | None. |
| A relay that is on, or belongs to a table being played on, can't be reassigned or removed. | The old lamp would stay lit with nothing to switch it off. | The owner turns it off first. |
| Boards and relay choices are not in the activity log; **Light on** and **Light off** are. | Only the owner can change them. | A settings change isn't traceable. |

Final review: self-review by the author (no subagent was asked for).

Deferred: on the owner's login at phone width, "Sign out" and "Close app" overlap in the PC app's top bar. It predates this step, and the app runs full screen on the PC.
