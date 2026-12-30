# Demo with a real light

The counter on this PC switches a real relay over the club's Wi-Fi. The board on
the club's wall holds an **ESP32 with 30 pins** in a socket.

## Before you leave: prepare the ESP32 (about 10 minutes)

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
