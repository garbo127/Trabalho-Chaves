// ============================================================
// esp32_bmp180_firmware.ino — ESP32 + BMP180 + PHP/MySQL
// ============================================================
// Função:
//   - Ler pressão e temperatura pelo BMP180 via I2C
//   - Se pressão < 100000 Pa: acende LED vermelho no GPIO 5
//   - Se pressão >= 100000 Pa: acende LED verde no GPIO 4
//   - Enviar dados para o servidor PHP via HTTP POST em JSON
// ============================================================

#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <Wire.h>
#include <Adafruit_BMP085.h>

// ── Configuração Wi-Fi ───────────────────────────────────────

const char* WIFI_SSID     = "Wokwi-GUEST";
const char* WIFI_PASSWORD = "";

// URL base da aplicação PHP
// Exemplo: http://SEU_IP/chaves
const char* SERVER_URL    = "http://56.124.102.67/chaves";

// ID único deste dispositivo
const char* DEVICE_ID     = "esp32-01";

// ── Pinos I2C do ESP32 ───────────────────────────────────────

#define SDA_PIN 21
#define SCL_PIN 22

// ── Pinos dos LEDs ───────────────────────────────────────────

#define PIN_LED_RED    5
#define PIN_LED_GREEN  4

// ── Limite de pressão ────────────────────────────────────────

const long PRESSURE_LIMIT_PA = 100000;

// ── Sensor BMP180 ────────────────────────────────────────────

Adafruit_BMP085 bmp;

// ── Estados internos ─────────────────────────────────────────

bool bmpOk = false;
int ledRedState = 0;
int ledGreenState = 0;

unsigned long lastPoll = 0;
const long POLL_INTERVAL = 1000;

void setup() {
    Serial.begin(115200);

    pinMode(PIN_LED_RED, OUTPUT);
    pinMode(PIN_LED_GREEN, OUTPUT);

    digitalWrite(PIN_LED_RED, LOW);
    digitalWrite(PIN_LED_GREEN, LOW);

    Wire.begin(SDA_PIN, SCL_PIN);

    if (bmp.begin()) {
        bmpOk = true;
        Serial.println("BMP180 inicializado com sucesso.");
    } else {
        bmpOk = false;
        Serial.println("Erro: BMP180 nao encontrado. Verifique SDA, SCL, VCC e GND.");
    }

    Serial.print("Conectando ao Wi-Fi");
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

    int attempts = 0;
    while (WiFi.status() != WL_CONNECTED && attempts < 20) {
        delay(500);
        Serial.print(".");
        attempts++;
    }

    if (WiFi.status() == WL_CONNECTED) {
        Serial.println("\nWi-Fi conectado!");
        Serial.print("IP local: ");
        Serial.println(WiFi.localIP());

        for (int i = 0; i < 3; i++) {
            digitalWrite(PIN_LED_GREEN, HIGH);
            delay(150);
            digitalWrite(PIN_LED_GREEN, LOW);
            delay(150);
        }
    } else {
        Serial.println("\nFalha no Wi-Fi — operando offline.");
    }
}

void loop() {
    if (!bmpOk) {
        digitalWrite(PIN_LED_RED, HIGH);
        digitalWrite(PIN_LED_GREEN, LOW);
        delay(1000);
        return;
    }

    float temperatureC = bmp.readTemperature();
    long pressurePa = bmp.readPressure();

    if (pressurePa < PRESSURE_LIMIT_PA) {
        ledRedState = 1;
        ledGreenState = 0;
        digitalWrite(PIN_LED_RED, HIGH);
        digitalWrite(PIN_LED_GREEN, LOW);
    } else {
        ledRedState = 0;
        ledGreenState = 1;
        digitalWrite(PIN_LED_RED, LOW);
        digitalWrite(PIN_LED_GREEN, HIGH);
    }

    Serial.println("==================================");
    Serial.print("Temperatura: ");
    Serial.print(temperatureC);
    Serial.println(" °C");

    Serial.print("Pressao: ");
    Serial.print(pressurePa);
    Serial.println(" Pa");

    Serial.print("LED vermelho GPIO 5: ");
    Serial.println(ledRedState ? "LIGADO" : "DESLIGADO");

    Serial.print("LED verde GPIO 4: ");
    Serial.println(ledGreenState ? "LIGADO" : "DESLIGADO");

    if (millis() - lastPoll >= POLL_INTERVAL) {
        lastPoll = millis();

        if (WiFi.status() == WL_CONNECTED) {
            reportAndReceive(pressurePa, temperatureC);
        } else {
            Serial.println("Wi-Fi desconectado. Tentando reconectar...");
            WiFi.disconnect();
            delay(1000);
            WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
            delay(5000);
        }
    }

    delay(500);
}

void reportAndReceive(long pressurePa, float temperatureC) {
    HTTPClient http;

    String url = String(SERVER_URL) + "/api/device.php";

    http.begin(url);
    http.addHeader("Content-Type", "application/json");

    StaticJsonDocument<256> payload;

    payload["device_id"] = DEVICE_ID;
    payload["pressure_pa"] = pressurePa;
    payload["temperature_c"] = temperatureC;
    payload["led_red"] = ledRedState;
    payload["led_green"] = ledGreenState;

    // Compatibilidade com o firmware anterior
    payload["button"] = ledRedState;
    payload["led"] = ledRedState;

    String body;
    serializeJson(payload, body);

    Serial.print("POST → ");
    Serial.println(body);

    int httpCode = http.POST(body);

    if (httpCode == 200) {
        String response = http.getString();
        Serial.print("Resposta: ");
        Serial.println(response);

        StaticJsonDocument<512> doc;
        DeserializationError err = deserializeJson(doc, response);

        if (!err && doc.containsKey("commands")) {
            JsonArray commands = doc["commands"].as<JsonArray>();

            for (JsonObject cmd : commands) {
                const char* command = cmd["command"];
                int value = cmd["value"];

                Serial.print("Comando recebido: ");
                Serial.print(command);
                Serial.print(" = ");
                Serial.println(value);

                if (strcmp(command, "led_red") == 0) {
                    ledRedState = value;
                    digitalWrite(PIN_LED_RED, ledRedState ? HIGH : LOW);
                }

                if (strcmp(command, "led_green") == 0) {
                    ledGreenState = value;
                    digitalWrite(PIN_LED_GREEN, ledGreenState ? HIGH : LOW);
                }

                if (strcmp(command, "led") == 0) {
                    ledRedState = value;
                    digitalWrite(PIN_LED_RED, ledRedState ? HIGH : LOW);
                }
            }
        }
    } else {
        Serial.print("Erro HTTP: ");
        Serial.println(httpCode);
    }

    http.end();
}

// ============================================================
// Ligações:
// BMP180 VCC → 3V3
// BMP180 GND → GND
// BMP180 SDA → GPIO 21
// BMP180 SCL → GPIO 22
// LED vermelho → GPIO 5 com resistor de 220 Ω
// LED verde    → GPIO 4 com resistor de 220 Ω
// ============================================================
