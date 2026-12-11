#include "esp_camera.h"
#include <WiFi.h>
#include <HTTPClient.h>
#include <base64.h>
#include <SPI.h>
#include <MFRC522.h>
#include <ArduinoJson.h>

// --- KONFIGURASI WI-FI & SERVER API ---
const char* ssid       = "GITA Private";
const char* password   = "fauzan30";
const char* server_url = "http://192.168.88.156/api/v1/absensi";
const char* card_validation_url = "http://192.168.88.156/api/v1/kartu/validasi";
const char* api_base_url = "http://192.168.88.156";

// --- IDENTITAS PERANGKAT (ubah sesuai ruangan: R1, R2, R3, ...) ---
const char* device_id       = "R3";
const char* heartbeat_url   = "http://192.168.88.156/api/v1/heartbeat";
const char* firmware_version = "1.0.0";

const unsigned long HEARTBEAT_INTERVAL = 60000UL; // kirim setiap 60 detik
unsigned long lastHeartbeatMs = 0;
const unsigned long SCAN_MODE_INTERVAL = 4000UL;
const unsigned long SCAN_MODE_FAILSAFE = 300000UL;
unsigned long lastScanModeCheckMs = 0;
unsigned long lastScanModeResponseMs = 0;
bool cardValidationMode = false;
bool scanModePaused = false;

// --- PIN BUZZER ---
#define BUZZER_PIN    14   // Ganti sesuai pin yang digunakan

// --- DEFINISI PIN RFID RC522 (SPI KUSTOM) ---
#define rfid_ss_pin    2
#define rfid_rst_pin  45
#define rfid_sck_pin   1
#define rfid_mosi_pin  3
#define rfid_miso_pin 46

MFRC522 rfid(rfid_ss_pin, rfid_rst_pin);

// --- SUSUNAN PIN KAMERA ESP32-S3 WROOM CAM ---
#define PWDN_GPIO_NUM   -1
#define RESET_GPIO_NUM  -1
#define XCLK_GPIO_NUM   15
#define SIOD_GPIO_NUM    4
#define SIOC_GPIO_NUM    5
#define Y9_GPIO_NUM     16
#define Y8_GPIO_NUM     17
#define Y7_GPIO_NUM     18
#define Y6_GPIO_NUM     12
#define Y5_GPIO_NUM     10
#define Y4_GPIO_NUM      8
#define Y3_GPIO_NUM      9
#define Y2_GPIO_NUM     11
#define VSYNC_GPIO_NUM   6
#define HREF_GPIO_NUM    7
#define PCLK_GPIO_NUM   13

// --- Buzzer ---
void beep(int count, int onMs, int offMs = 80) {
  for (int i = 0; i < count; i++) {
    digitalWrite(BUZZER_PIN, HIGH);
    delay(onMs);
    digitalWrite(BUZZER_PIN, LOW);
    if (i < count - 1) delay(offMs);
  }
}

// ✅ Absen masuk  — 2 beep pendek
void buzzerMasuk()        { beep(2, 100, 80); }
// ✅ Absen pulang — 1 beep panjang
void buzzerKeluar()       { beep(1, 600); }
// ⚠️ Sudah lengkap / terlalu cepat — 3 beep sedang
void buzzerDitolak()      { beep(3, 200, 100); }
// ❌ Kartu tidak dikenal / error — 3 beep cepat
void buzzerError()        { beep(3, 80, 60); }

// --- Cetak garis pemisah ---
void printLine() {
  Serial.println("======================================");
}

// --- Parse & tampilkan response JSON dari server ---
void tampilkanRespon(int httpCode, const String& responseBody) {
  printLine();
  Serial.println("       RESPON SERVER");
  printLine();

  // Kartu tidak dikenal (404) atau error lain sebelum parse
  if (httpCode == 404) {
    Serial.println("  STATUS  : KARTU TIDAK DIKENAL");
    Serial.println("  PESAN   : Kartu belum terdaftar di sistem");
    printLine();
    buzzerError();
    return;
  }

  // Parse JSON
  JsonDocument doc;
  DeserializationError err = deserializeJson(doc, responseBody);

  if (err) {
    // Gagal parse – tampilkan raw response
    Serial.printf("  HTTP    : %d\n", httpCode);
    Serial.println("  RESPON  : " + responseBody);
    printLine();
    buzzerError();
    return;
  }

  bool    success = doc["success"] | false;
  String  status  = doc["status"]  | "unknown";
  String  pesan   = doc["message"] | "-";

  if (success) {
    // Normalkan status ke huruf besar untuk Serial Monitor
    String statusUpper = status;
    statusUpper.toUpperCase();
    Serial.printf("  STATUS  : %s\n",  statusUpper.c_str());
    Serial.printf("  PESAN   : %s\n",  pesan.c_str());

    JsonObject data = doc["data"];
    if (!data.isNull()) {
      // Nama & kelas siswa
      if (data["siswa"]["nama"].is<const char*>()) {
        Serial.printf("  NAMA    : %s\n", (const char*)data["siswa"]["nama"]);
      }
      if (data["siswa"]["kelas"].is<const char*>()) {
        Serial.printf("  KELAS   : %s\n", (const char*)data["siswa"]["kelas"]);
      }

      // Waktu
      if (data["tanggal"].is<const char*>()) {
        Serial.printf("  TANGGAL : %s\n", (const char*)data["tanggal"]);
      }
      if (data["waktu_masuk"].is<const char*>()) {
        Serial.printf("  MASUK   : %s\n", (const char*)data["waktu_masuk"]);
      }
      if (data["waktu_keluar"].is<const char*>()) {
        Serial.printf("  KELUAR  : %s\n", (const char*)data["waktu_keluar"]);
      }
      if (data["durasi"].is<const char*>()) {
        Serial.printf("  DURASI  : %s jam\n", (const char*)data["durasi"]);
      }
    }

    printLine();
    if (status == "masuk")  buzzerMasuk();
    else if (status == "keluar") buzzerKeluar();
    else buzzerDitolak();

  } else {
    // Gagal / ditolak server
    String statusUpper = status;
    statusUpper.toUpperCase();
    Serial.printf("  STATUS  : %s\n", statusUpper.c_str());
    Serial.printf("  PESAN   : %s\n", pesan.c_str());
    Serial.printf("  HTTP    : %d\n", httpCode);
    printLine();
    // sudah_lengkap / terlalu_cepat → ditolak; lainnya → error
    if (status == "sudah_lengkap" || status == "terlalu_cepat") buzzerDitolak();
    else buzzerError();
    return;
  }
}

// --- Kirim heartbeat ke server ---
void sendHeartbeat() {
  if (WiFi.status() != WL_CONNECTED) return;

  WiFiClient client;
  HTTPClient http;
  http.begin(client, heartbeat_url);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept",       "application/json");
  http.setTimeout(5000);

  String ip   = WiFi.localIP().toString();
  String body = "{\"device_id\":\"" + String(device_id)
              + "\",\"ip\":\""       + ip
              + "\",\"firmware_version\":\"" + String(firmware_version) + "\"}";

  int code = http.POST(body);
  http.end();

  Serial.printf("[HB] device=%s ip=%s → HTTP %d\n", device_id, ip.c_str(), code);
}

// Mode validation hanya memeriksa UID dan memakai endpoint terpisah dari absensi.
void refreshScanMode() {
  if (WiFi.status() != WL_CONNECTED) {
    if (cardValidationMode && lastScanModeResponseMs > 0 && millis() - lastScanModeResponseMs >= SCAN_MODE_FAILSAFE) {
      cardValidationMode = false;
      scanModePaused = true;
      Serial.println("[MODE] Server tidak merespons; scan dihentikan sementara demi keamanan.");
    }
    return;
  }

  WiFiClient client;
  HTTPClient http;
  String modeUrl = String(api_base_url) + "/api/v1/devices/" + String(device_id) + "/scan-mode";
  http.begin(client, modeUrl);
  http.addHeader("Accept", "application/json");
  http.setTimeout(2000);

  int code = http.GET();
  bool receivedMode = false;
  String reportedMode = "attendance";
  if (code == HTTP_CODE_OK) {
    JsonDocument doc;
    DeserializationError err = deserializeJson(doc, http.getString());
    if (!err) {
      bool validationMode = String((const char*)(doc["mode"] | "attendance")) == "validation";
      bool needsAcknowledgement = !(doc["acknowledged"] | true);
      reportedMode = validationMode ? "validation" : "attendance";
      if (validationMode != cardValidationMode) {
        cardValidationMode = validationMode;
        Serial.printf("[MODE] Perangkat beralih ke %s.\n", cardValidationMode ? "cek kartu" : "absensi");
      }
      lastScanModeResponseMs = millis();
      scanModePaused = false;
      receivedMode = needsAcknowledgement;
    }
  } else if (cardValidationMode && lastScanModeResponseMs > 0 && millis() - lastScanModeResponseMs >= SCAN_MODE_FAILSAFE) {
    cardValidationMode = false;
    scanModePaused = true;
    Serial.println("[MODE] Server tidak merespons; scan dihentikan sementara demi keamanan.");
  }

  http.end();

  if (receivedMode) {
    WiFiClient ackClient;
    HTTPClient ackHttp;
    String ackUrl = String(api_base_url) + "/api/v1/devices/" + String(device_id) + "/scan-mode/ack";
    ackHttp.begin(ackClient, ackUrl);
    ackHttp.addHeader("Content-Type", "application/json");
    ackHttp.addHeader("Accept", "application/json");
    ackHttp.setTimeout(2000);
    String ackBody = "{\"mode\":\"" + reportedMode + "\"}";
    ackHttp.POST(ackBody);
    ackHttp.end();
  }
}

void sendCardValidation(const String& rfidUid) {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[ERROR] WiFi terputus! Tidak dapat memeriksa kartu.");
    buzzerError();
    return;
  }

  String jsonBody = "{\"rfid_uid\":\"" + rfidUid
                  + "\",\"device_id\":\"" + String(device_id) + "\"}";
  WiFiClient client;
  HTTPClient http;
  http.begin(client, card_validation_url);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.setTimeout(5000);

  int httpCode = http.POST(jsonBody);
  String responseBody = httpCode > 0 ? http.getString() : "";
  http.end();

  printLine();
  Serial.println("       HASIL CEK KARTU");
  printLine();
  if (httpCode != HTTP_CODE_OK) {
    Serial.printf("  HTTP    : %d\n", httpCode);
    Serial.println("  STATUS  : GAGAL MEMERIKSA KARTU");
    printLine();
    buzzerError();
    return;
  }

  JsonDocument doc;
  DeserializationError err = deserializeJson(doc, responseBody);
  if (err) {
    Serial.println("  STATUS  : RESPON SERVER TIDAK VALID");
    printLine();
    buzzerError();
    return;
  }

  String status = doc["status"] | "unknown";
  Serial.printf("  STATUS  : %s\n", status.c_str());
  Serial.printf("  PESAN   : %s\n", (const char*)(doc["message"] | "-"));
  JsonObject student = doc["student"];
  if (!student.isNull()) {
    Serial.printf("  NAMA    : %s\n", (const char*)(student["nama"] | "-"));
    Serial.printf("  KELAS   : %s\n", (const char*)(student["kelas"] | "-"));
  }
  printLine();

  if (status == "active") buzzerMasuk();
  else if (status == "inactive") buzzerDitolak();
  else buzzerError();
}

void setup() {
  Serial.begin(115200);
  delay(2000);

  printLine();
  Serial.println("   SISTEM ABSENSI RFID + KAMERA");
  printLine();

  // 1. Inisialisasi Buzzer
  pinMode(BUZZER_PIN, OUTPUT);
  digitalWrite(BUZZER_PIN, LOW);
  beep(1, 80);   // beep singkat tanda sistem menyala

  // 2. Inisialisasi Bus SPI Kustom & RFID
  SPI.begin(rfid_sck_pin, rfid_miso_pin, rfid_mosi_pin, rfid_ss_pin);
  rfid.PCD_Init();
  Serial.println("[OK] Modul RFID RC522 Siap.");

  // 2. Konfigurasi Kamera (Resolusi XGA)
  camera_config_t config;
  config.ledc_channel  = LEDC_CHANNEL_0;
  config.ledc_timer    = LEDC_TIMER_0;
  config.pin_d0        = Y2_GPIO_NUM;
  config.pin_d1        = Y3_GPIO_NUM;
  config.pin_d2        = Y4_GPIO_NUM;
  config.pin_d3        = Y5_GPIO_NUM;
  config.pin_d4        = Y6_GPIO_NUM;
  config.pin_d5        = Y7_GPIO_NUM;
  config.pin_d6        = Y8_GPIO_NUM;
  config.pin_d7        = Y9_GPIO_NUM;
  config.pin_xclk      = XCLK_GPIO_NUM;
  config.pin_pclk      = PCLK_GPIO_NUM;
  config.pin_vsync     = VSYNC_GPIO_NUM;
  config.pin_href      = HREF_GPIO_NUM;
  config.pin_sccb_sda  = SIOD_GPIO_NUM;
  config.pin_sccb_scl  = SIOC_GPIO_NUM;
  config.pin_pwdn      = PWDN_GPIO_NUM;
  config.pin_reset     = RESET_GPIO_NUM;
  config.xclk_freq_hz  = 20000000;
  config.pixel_format  = PIXFORMAT_JPEG;
  config.frame_size    = FRAMESIZE_XGA;
  config.jpeg_quality  = 12;
  config.fb_count      = 2;

  if (esp_camera_init(&config) != ESP_OK) {
    Serial.println("[ERROR] Gagal menginisialisasi kamera!");
    while (1) { delay(1000); }
  }
  Serial.println("[OK] Kamera Siap.");

  // 3. Menghubungkan ke Wi-Fi
  Serial.printf("[..] Menghubungkan ke WiFi: %s\n", ssid);
  WiFi.begin(ssid, password);
  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
  }
  Serial.printf("\n[OK] WiFi Terhubung! IP: %s\n", WiFi.localIP().toString().c_str());

  // Heartbeat pertama segera setelah WiFi tersambung
  sendHeartbeat();
  lastHeartbeatMs = millis();
  refreshScanMode();
  lastScanModeCheckMs = millis();

  printLine();
  Serial.println("  Silakan tap kartu RFID...");
}

void loop() {
  // Heartbeat periodik (non-blocking)
  if (millis() - lastHeartbeatMs >= HEARTBEAT_INTERVAL) {
    lastHeartbeatMs = millis();
    sendHeartbeat();
  }
  if (millis() - lastScanModeCheckMs >= SCAN_MODE_INTERVAL) {
    lastScanModeCheckMs = millis();
    refreshScanMode();
  }

  if (!rfid.PICC_IsNewCardPresent()) return;
  if (!rfid.PICC_ReadCardSerial())   return;

  // 1. Baca UID kartu RFID
  String rfid_uid = "";
  for (byte i = 0; i < rfid.uid.size; i++) {
    if (rfid.uid.uidByte[i] < 0x10) rfid_uid += "0";
    rfid_uid += String(rfid.uid.uidByte[i], HEX);
  }
  rfid_uid.toUpperCase();

  printLine();
  Serial.printf("  KARTU TERDETEKSI\n");
  Serial.printf("  UID: %s\n", rfid_uid.c_str());

  if (scanModePaused) {
    Serial.println("[MODE] Scan diabaikan karena status mode server belum diketahui.");
    buzzerError();
  } else if (cardValidationMode) {
    sendCardValidation(rfid_uid);
  } else {
  // 2. Ambil Foto
  Serial.println("[..] Mengambil foto...");
  camera_fb_t* fb = esp_camera_fb_get();
  if (!fb) {
    Serial.println("[ERROR] Gagal mengambil foto!");
    buzzerError();
    rfid.PICC_HaltA();
    return;
  }
  Serial.printf("[OK] Foto berhasil (%u bytes)\n", fb->len);

  // 3. Encode ke Base64
  String gambarBase64 = base64::encode(fb->buf, fb->len);
  esp_camera_fb_return(fb);

  // 4. Susun JSON payload
  String jsonBody = "{\"rfid_uid\":\"" + rfid_uid
                  + "\",\"image_data\":\"" + gambarBase64
                  + "\",\"device_id\":\"" + String(device_id) + "\"}";
  Serial.printf("[OK] Ukuran payload: %u bytes | Heap bebas: %u bytes\n", jsonBody.length(), ESP.getFreeHeap());

  // 5. Kirim ke API
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[ERROR] WiFi terputus! Tidak dapat mengirim data.");
    rfid.PICC_HaltA();
    delay(2000);
    return;
  }

  Serial.println("[..] Mengirim data ke server...");
  WiFiClient client;
  HTTPClient http;
  http.begin(client, server_url);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");

  int httpCode = http.POST(jsonBody);

  if (httpCode > 0) {
    String responseBody = http.getString();
    tampilkanRespon(httpCode, responseBody);
  } else {
    printLine();
    Serial.println("  STATUS  : GAGAL KONEKSI");
    Serial.printf("  ERROR   : %s\n", http.errorToString(httpCode).c_str());
    printLine();
    buzzerError();
  }

  http.end();
  }

  rfid.PICC_HaltA();

  Serial.println("  Menunggu tap kartu berikutnya...\n");
  delay(2000);
}
