# Demo with a real light

The counter on this PC switches a real relay over the club's Wi-Fi. The board on
the club's wall holds an **ESP32 with 30 pins** in a socket.

## With only an ESP8266: use its own relay board

An ESP8266 (NodeMCU) can't go in the club's box. On its own 4-relay board (the
one whose relays are on D1, D4, D5 and D6) it gives the same show without
touching the club's wiring: each relay clicks and its small light comes on.

1. Take the NodeMCU off the relay board and connect it by USB. Install Tasmota
   and join the Wi-Fi as in steps 2 and 3 below.
2. In its console, one line at a time. It restarts after the second:

   ```
   Template {"NAME":"Six Pocket","GPIO":[0,0,225,0,0,224,0,0,227,0,226,0,0,0],"FLAG":0,"BASE":18}
   ```

   ```
   Module 0
   ```

3. Unplug the USB, put it back on its relay board the way it was, and power the
   board with its 5 V supply. Leave the green terminals empty.
4. Press the four buttons on its page. If a relay is on when the page says OFF,
   use 257, 256, 259 and 258 in place of 225, 224, 227 and 226.
5. **Start demo.bat**, then **Lights**: add the board, choose relay 1 for
   Snooker 1, and press **Test**.

**Or with the Arduino IDE instead of Tasmota:** upload
`arduino/sixpocket-lights/sixpocket-lights.ino` (board **NodeMCU 1.0 (ESP-12E
Module)**), with the Wi-Fi name and password filled in at the top. The Serial
Monitor at 115200 shows the address. The counter can't tell the difference.
Don't commit the file with the real password in it.

A real lamp on it is mains wiring: only an electrician, with the power off.

## Before you leave: prepare an ESP32 for the club's box (about 10 minutes)

Only the ESP32 on a USB cable. Nothing else connected to it.

1. Read the metal cover or the label. It must be an **ESP32**, 30 pins (15 on
   each side). An ESP8266 / NodeMCU does not go in this board, even if it fits.
2. In Chrome or Edge open `https://tasmota.github.io/install/`, choose
   **Tasmota**, press **Connect**, pick the USB port and install. If no port is
   listed, try another USB cable (many only charge), then install the CP210x or
   CH340 driver. If it stays on "Connecting", hold the board's **BOOT** button.
3. Give it the club's Wi-Fi name and password, exactly as written, capitals
   included. Away from the club, use a phone hotspot now and change it there
   (**Configuration > WiFi**). It needs 2.4 GHz.
4. Open the address it shows. Go to **Tools > Console** (or **Consoles >
   Console**) and enter this line. The board restarts.

   ```
   Backlog Gpio19 224; Gpio18 225; Gpio5 226; Gpio17 227
   ```

5. Its page now has four buttons. Then set a password for the board:

   ```
   WebPassword YOUR-PASSWORD
   ```

6. Double-click **Start demo.bat** once at home: the first start downloads what
   it needs.

## At the club

The box has 240 V inside. **Switch off its mains supply at the breaker, unplug
the 5 V plug, and have the electrician check it is dead** before opening it. Don't
touch the green terminals.

1. Take a photo of the ESP32 in its socket: which end the USB port is at.
2. Pull it straight out and **keep it safe**: it holds the club's present
   program. Putting it back undoes everything.
3. Push the new one in the same way round, every pin in its hole. Close the box,
   then 5 V, then mains.
4. Put this PC on the same Wi-Fi and open the board's address. If it doesn't
   open, find the address in the router's list of devices.
5. Press the four buttons and note which lamp each one is. If a lamp is on when
   the page says OFF, enter this instead of the line above:

   ```
   Backlog Gpio19 256; Gpio18 257; Gpio5 258; Gpio17 259
   ```

6. **Start demo.bat**, sign in on the counter as the owner, press **Lights**, and
   add the board: a name, its address, its password. It says **Answering**.
7. Choose the relay for each table and press **Test**: 3 seconds of light.

## On an iPad

Use **Start demo for iPad.bat** instead. The PC still runs everything and must
stay on and awake; the iPad, on the same Wi-Fi, opens the address its window
shows (like `http://192.168.1.20:8001`) in Safari. If Windows asks about PHP and
the network, press **Allow**. Anyone on that Wi-Fi can open the demo, so close
the window afterwards.

## The show

1. The website on a phone-sized window: book a table.
2. The counter: press the table, **Start**. The real lamp comes on, and the
   table lights up on the map.
3. Add a cold coffee from the photo menu.
4. **Stop**: the lamp goes off and the bill is ready.
5. Turn off the internet but leave the Wi-Fi on: start and stop still work.

## If something fails

- **Light isn't answering:** PC and board on the same Wi-Fi? Does the board's
  page open in the browser? Has its address changed?
- **The board never joins the Wi-Fi:** Tasmota's documentation advises against
  spaces in a Wi-Fi name. Use a phone hotspot with a one-word name for the board
  and the PC.
- **The board is not ready at all:** the counter still works, without the lamp.
- **Go back:** power off, put the old ESP32 back.
