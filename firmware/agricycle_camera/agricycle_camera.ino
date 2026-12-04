#include "esp_camera.h"
#include <WiFi.h>
#include <WebServer.h>
#if __has_include(<esp_arduino_version.h>)
#include <esp_arduino_version.h>
#endif

const char *AP_SSID = "AgriCycle-Camera";
const char *AP_PASSWORD = "followthecrown";

WebServer controlServer(80);
WiFiServer streamServer(81);

bool allowedOrigin(const String &origin) {
  return origin == "http://localhost:8081"
      || origin == "http://127.0.0.1:8081"
      || origin == "http://192.168.4.1";
}

bool startCamera() {
  camera_config_t config = {};
  config.ledc_channel = LEDC_CHANNEL_0;
  config.ledc_timer = LEDC_TIMER_0;
  config.pin_d0 = 5;
  config.pin_d1 = 18;
  config.pin_d2 = 19;
  config.pin_d3 = 21;
  config.pin_d4 = 36;
  config.pin_d5 = 39;
  config.pin_d6 = 34;
  config.pin_d7 = 35;
  config.pin_xclk = 0;
  config.pin_pclk = 22;
  config.pin_vsync = 25;
  config.pin_href = 23;
#if defined(ESP_ARDUINO_VERSION_MAJOR) && ESP_ARDUINO_VERSION_MAJOR >= 3
  config.pin_sccb_sda = 26;
  config.pin_sccb_scl = 27;
#else
  config.pin_sscb_sda = 26;
  config.pin_sscb_scl = 27;
#endif
  config.pin_pwdn = 32;
  config.pin_reset = -1;
  config.xclk_freq_hz = 20000000;
  config.pixel_format = PIXFORMAT_JPEG;
  config.frame_size = psramFound() ? FRAMESIZE_VGA : FRAMESIZE_QVGA;
  config.jpeg_quality = psramFound() ? 12 : 15;
  config.fb_count = psramFound() ? 2 : 1;

  return esp_camera_init(&config) == ESP_OK;
}

void handleRoot() {
  controlServer.send(200, "text/html",
    "<!doctype html><html><meta name='viewport' content='width=device-width,initial-scale=1'>"
    "<title>AgriCycle Camera</title><body style='font-family:sans-serif;text-align:center'>"
    "<h1>AgriCycle Camera</h1><p>Connect to this camera from AgriCycle on this computer.</p>"
    "<img style='max-width:100%' src='http://192.168.4.1:81/stream' alt='Live camera stream'>"
    "</body></html>");
}

void handleStreamClient() {
  WiFiClient client = streamServer.available();
  if (!client) {
    return;
  }

  client.setTimeout(3000);
  String requestLine = client.readStringUntil('\n');
  requestLine.trim();
  String origin;
  while (client.connected()) {
    String header = client.readStringUntil('\n');
    header.trim();
    if (header.length() == 0) {
      break;
    }
    if (header.startsWith("Origin:")) {
      origin = header.substring(7);
      origin.trim();
    }
  }

  if (!requestLine.startsWith("GET /stream")) {
    client.print("HTTP/1.1 404 Not Found\r\nConnection: close\r\n\r\n");
    client.stop();
    return;
  }
  if (origin.length() > 0 && !allowedOrigin(origin)) {
    client.print("HTTP/1.1 403 Forbidden\r\nConnection: close\r\n\r\n");
    client.stop();
    return;
  }

  client.print("HTTP/1.1 200 OK\r\n");
  client.print("Content-Type: multipart/x-mixed-replace; boundary=frame\r\n");
  if (origin.length() > 0) {
    client.print("Access-Control-Allow-Origin: ");
    client.print(origin);
    client.print("\r\nVary: Origin\r\n");
  }
  client.print("Cache-Control: no-store\r\nConnection: close\r\n\r\n");
  client.flush();

  while (client.connected()) {
    camera_fb_t *frame = esp_camera_fb_get();
    if (!frame) {
      delay(40);
      continue;
    }

    client.print("--frame\r\nContent-Type: image/jpeg\r\nContent-Length: ");
    client.print((unsigned long)frame->len);
    client.print("\r\n\r\n");
    size_t written = client.write(frame->buf, frame->len);
    client.print("\r\n");
    esp_camera_fb_return(frame);
    if (written == 0) {
      break;
    }
    delay(50);
  }
  client.stop();
}

void setup() {
  Serial.begin(115200);
  if (!startCamera()) {
    Serial.println("Camera initialization failed. Check the board model and camera connection.");
    while (true) {
      delay(1000);
    }
  }

  WiFi.mode(WIFI_AP);
  if (!WiFi.softAP(AP_SSID, AP_PASSWORD, 1, 0, 2)) {
    Serial.println("Could not start the camera Wi-Fi access point.");
    while (true) {
      delay(1000);
    }
  }

  controlServer.on("/", HTTP_GET, handleRoot);
  controlServer.begin();
  streamServer.begin();
  Serial.print("Camera Wi-Fi: ");
  Serial.println(AP_SSID);
  Serial.print("Camera address: http://");
  Serial.println(WiFi.softAPIP());
  Serial.println("AgriCycle live stream: http://192.168.4.1:81/stream");
}

void loop() {
  controlServer.handleClient();
  handleStreamClient();
  delay(2);
}
