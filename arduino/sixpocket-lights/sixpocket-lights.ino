// The Six Pocket: light board (ESP8266 NodeMCU on a 4-relay board).
// Arduino IDE: board "NodeMCU 1.0 (ESP-12E Module)", Serial Monitor at 115200.
//
// It answers the counter the way Tasmota does:
//   /cm?cmnd=State       -> {"POWER1":"OFF","POWER2":"OFF",...}
//   /cm?cmnd=Power1 ON   -> {"POWER1":"ON"}

#include <ESP8266WiFi.h>
#include <ESP8266WebServer.h>
#include <EEPROM.h>

// ---------- change these ----------
const char *WIFI_NAME = "YOUR-WIFI-NAME";
const char *WIFI_PASSWORD = "YOUR-WIFI-PASSWORD";
const char *BOARD_PASSWORD = "";  // optional; type the same one on the counter
const bool RELAY_ON = HIGH;       // relays work backwards? change HIGH to LOW
// ----------------------------------

const uint8_t PINS[4] = {D1, D4, D5, D6};  // relay 1, 2, 3, 4
const uint8_t SAVED = 0xA0;                // marks a saved state in memory

ESP8266WebServer server(80);
bool on[4] = {false, false, false, false};
bool wasConnected = false;

void setRelay(int i, bool value) {
  if (on[i] == value) return;  // the memory wears out, so write only changes
  on[i] = value;
  digitalWrite(PINS[i], value ? RELAY_ON : !RELAY_ON);
  uint8_t bits = SAVED;
  for (int r = 0; r < 4; r++) if (on[r]) bits |= 1 << r;
  EEPROM.write(0, bits);
  EEPROM.commit();
  Serial.printf("Relay %d %s\n", i + 1, value ? "ON" : "OFF");
}

String power(int i) {
  return "\"POWER" + String(i + 1) + "\":\"" + (on[i] ? "ON" : "OFF") + "\"";
}

bool allowed() {
  if (BOARD_PASSWORD[0] == 0) return true;
  if (server.arg("user") == "admin" && server.arg("password") == BOARD_PASSWORD) return true;
  return server.authenticate("admin", BOARD_PASSWORD);
}

void answer(const String &json) {
  server.send(200, "application/json", json);
}

void handleCommand() {
  if (!allowed()) return answer("{\"WARNING\":\"Need user=<username>&password=<password>\"}");

  String command = server.arg("cmnd");
  command.trim();
  command.toUpperCase();

  if (command == "STATE") {
    return answer("{" + power(0) + "," + power(1) + "," + power(2) + "," + power(3) + "}");
  }
  if (command.startsWith("POWER") && command.length() >= 6) {
    int i = command.charAt(5) - '1';
    String wanted = command.substring(6);
    wanted.trim();
    if (i >= 0 && i < 4 && (wanted == "ON" || wanted == "OFF" || wanted == "")) {
      if (wanted != "") setRelay(i, wanted == "ON");
      return answer("{" + power(i) + "}");
    }
  }
  answer("{\"Command\":\"Unknown\"}");
}

// A page with four buttons, to try the relays from a phone.
void handlePage() {
  if (!allowed()) return server.requestAuthentication();

  String page = F("<!DOCTYPE html><meta name=viewport content='width=device-width'><title>Six Pocket lights</title>"
                  "<style>body{font-family:sans-serif;background:#111;color:#fff;text-align:center}"
                  "button{width:90%;max-width:360px;margin:8px;padding:18px;font-size:20px;border:0;border-radius:12px;background:#333;color:#fff}"
                  ".on{background:#fa026b}</style><h1>Six Pocket lights</h1>");
  for (int i = 0; i < 4; i++) {
    String n = String(i + 1);
    page += "<button class='" + String(on[i] ? "on" : "") + "' onclick=\"fetch('/cm?cmnd=Power" + n + "%20" + (on[i] ? "OFF" : "ON") +
            "').then(()=>location.reload())\">Relay " + n + ": " + (on[i] ? "ON" : "OFF") + "</button><br>";
  }
  server.send(200, "text/html", page);
}

void setup() {
  // Relays first: back to how they were before the power went.
  EEPROM.begin(4);
  uint8_t bits = EEPROM.read(0);
  for (int i = 0; i < 4; i++) {
    on[i] = (bits & 0xF0) == SAVED && (bits & (1 << i));
    digitalWrite(PINS[i], on[i] ? RELAY_ON : !RELAY_ON);
    pinMode(PINS[i], OUTPUT);
  }

  Serial.begin(115200);
  Serial.printf("\n\nSix Pocket lights. Joining \"%s\"...\n", WIFI_NAME);

  WiFi.persistent(false);
  WiFi.mode(WIFI_STA);
  WiFi.setSleepMode(WIFI_NONE_SLEEP);  // answers faster
  WiFi.setAutoReconnect(true);
  WiFi.begin(WIFI_NAME, WIFI_PASSWORD);

  server.on("/", handlePage);
  server.on("/cm", handleCommand);
  server.begin();
}

void loop() {
  server.handleClient();

  bool connected = WiFi.status() == WL_CONNECTED;
  if (connected && !wasConnected) {
    Serial.print("Connected. Type this address on the counter: ");
    Serial.println(WiFi.localIP());
  }
  if (!connected && wasConnected) Serial.println("Wi-Fi lost, trying again...");
  wasConnected = connected;

  static unsigned long lastNote = 0;
  if (!connected && millis() - lastNote > 10000) {
    lastNote = millis();
    Serial.println("Not connected. Check the Wi-Fi name and password (capitals count), and that it is 2.4 GHz.");
  }
  delay(1);
}
