# The 3D floor map on the counter

**Approved 30 Dec 2026**: layout B (one big map, a panel for the tapped table),
with the camera moved to the wall behind Pool 2 and closer in, so tables are
easy to tap. The user drew the viewpoint on the mockup.

## What staff see
- The booking site's 3D map fills the screen, seen from the right-hand wall:
  PS5s and pool on the left, snooker on the right, café and entry at the back.
- Playing: lights on, the player moving, time and table amount on the label.
  Free: lights off. Booked: amber with the booking time. Blocked or switched
  off: dimmed, with a lock.
- Tapping a table or its label opens its panel: the same card as before, with
  the same buttons. Tapping it again, tapping the floor or Escape closes it.
- **Hide map** swaps the map for the six cards; **Show map** swaps back. The device remembers.
- Phones (under 900px): the map on top, all six cards below. Tapping a table
  scrolls to its card.
- The website's Tables page is the same screen, so it gets the same map.

## Approaches
- A, map beside six cards: one tap to act, but a smaller map. Not chosen.
- **B, map with a panel: chosen by the user.**
- For the new angle: rotating the camera would need the furniture's other
  sides and new player pictures. Instead the room is laid out a quarter turn
  round and seen by the same camera, so everything drawn already still fits.

## Rules
- The map shows the game's state, not the real lamp. Light warnings stay on the card.
- The camera stands still (no sway, no drag), so a tap never misses.
- Labels are real buttons, so the keyboard and screen readers work too.
- The map lives outside Livewire's updates and reads its data from one attribute.
- It works offline and stops drawing when hidden. No new library.

## Changes after the first version (30 Dec, asked for by the user)
- Zoomed to the tables, not the whole floor.
- PS5 TVs show static when free and a football game when played, on the booking site too.
- The view is square on, with walls round the room, a doorway for the entry, and a
  brighter floor. Unlit tables are dimmer than lit ones but clear to see.
- Clean tiles and painted walls with a very fine procedural grain (SVG feTurbulence,
  no photos; large cloudy noise looked dirty) and ambient
  occlusion: painted soft shade (`--ao` in counter.css) in the corners, along the
  walls, under the furniture and at each table leg. Nothing is computed while it runs.
- Tables in play light the floor round them; a PS5 in play glows blue.
- ACES filmic tone curve (Narkowicz's fit, exposure 1.25) over the scene and players,
  not the names. It is an SVG lookup on 8-bit colours, not HDR. A device that can't
  hold 25 frames a second with it drops it until the app is opened again.

**Real tables.** The snooker and pool tables are pictures of the client's 3D models, lit and
unlit, taken from the map's own camera (`scripts/table-renders`, run with Blender's `bpy`; the
raw models are not in the repo). So the camera is fixed at 52 degrees and only zooms. A picture
belongs to one position: a table the owner moves or resizes falls back to the drawn table until
new pictures are taken.

**Dark floor, sharper room.** The floor is near-black tiles. The room is laid out at double size
(`zoom: 2`) and shrunk back, because browsers draw tilted layers at their laid-out size. Map
tables use the class `tbl`; `tb` is the counter's toolbar button.
