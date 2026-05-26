// ============================================================
// esp32_bmp180_potenciometro_0_3v3.ino
//
// Simulação do BMP180 por potenciômetro no ESP32
// Leitura analógica no GPIO 34 com escala de 0 a 3,3 V
// Envio HTTP JSON para PHP/MySQL
// ============================================================
//
// Ligação do potenciômetro:
//
//   3V3  ───── terminal lateral do potenciômetro
//   GND  ───── outro terminal lateral do potenciômetro
//   GPIO34 ─── terminal central do potenciômetro
//
// Observação:
//   GPIO34 é apenas entrada. Ele é adequado para leitura analógica.
//   Nunca aplique tensão acima de 3,3 V no GPIO34.
// ============================================================

#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>

// ------------------------------------------------------------
// Wi-Fi
// ------------------------------------------------------------

// Para Wokwi:
const char* WIFI_SSID     = "Wokwi-GUEST";
const char* WIFI_PASSWORD = "";

// Para ESP32 físico, substitua pelas credenciais reais de uma rede 2,4 GHz:
// const char* WIFI_SSID     = "NOME_DA_SUA_REDE";
// const char* WIFI_PASSWORD = "SENHA_DA_SUA_REDE";

// ------------------------------------------------------------
// Servidor
// ------------------------------------------------------------

const char* SERVER_URL = "http://56.124.102.67/bmp180";
const char* DEVICE_ID  = "esp32-01";

// ------------------------------------------------------------
// Entrada analógica
// ------------------------------------------------------------

#define PIN_PRESSURE_ADC 34

const float VREF = 3.3;
const float ADC_MAX = 4095.0;

// ------------------------------------------------------------
// Temporizações
// ------------------------------------------------------------

const unsigned long SEND_INTERVAL = 2000;
const unsigned long WIFI_RETRY_INTERVAL = 10000;
const unsigned long WIFI_CONNECT_TIMEOUT = 15000;

unsigned long lastSend = 0;
unsigned long lastWiFiAttempt = 0;

bool wifiConnecting = false;
bool wifiWasConnected = false;

// ============================================================
// Diagnóstico Wi-Fi
// ============================================================

const char* wifiStatusToText(wl_status_t status) {
    switch (status) {
        case WL_IDLE_STATUS:
            return "WL_IDLE_STATUS";
        case WL_NO_SSID_AVAIL:
            return "WL_NO_SSID_AVAIL - rede nao encontrada";
        case WL_SCAN_COMPLETED:
            return "WL_SCAN_COMPLETED";
        case WL_CONNECTED:
            return "WL_CONNECTED - conectado";
        case WL_CONNECT_FAILED:
            return "WL_CONNECT_FAILED - falha de conexao";
        case WL_CONNECTION_LOST:
            return "WL_CONNECTION_LOST - conexao perdida";
        case WL_DISCONNECTED:
            return "WL_DISCONNECTED - desconectado";
        default:
            return "STATUS_DESCONHECIDO";
    }
}

void printWiFiDiagnostics() {
    Serial.println();
    Serial.println("========== DIAGNOSTICO WI-FI ==========");
    Serial.print("SSID: ");
    Serial.println(WIFI_SSID);
    Serial.print("Status: ");
    Serial.println(wifiStatusToText(WiFi.status()));

    if (WiFi.status() == WL_CONNECTED) {
        Serial.print("IP local: ");
        Serial.println(WiFi.localIP());
        Serial.print("Gateway: ");
        Serial.println(WiFi.gatewayIP());
        Serial.print("DNS: ");
        Serial.println(WiFi.dnsIP());
        Serial.print("RSSI: ");
        Serial.print(WiFi.RSSI());
        Serial.println(" dBm");
    }

    Serial.println("=======================================");
}

void startWiFiConnection() {
    if (WiFi.status() == WL_CONNECTED) {
        return;
    }

    Serial.println();
    Serial.println("[WIFI] Iniciando tentativa de conexao...");

    WiFi.mode(WIFI_STA);
    WiFi.setAutoReconnect(true);
    WiFi.persistent(false);
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

    wifiConnecting = true;
    lastWiFiAttempt = millis();
}

void maintainWiFi() {
    wl_status_t status = WiFi.status();

    if (status == WL_CONNECTED) {
        if (!wifiWasConnected) {
            Serial.println("[WIFI] Conectado com sucesso.");
            printWiFiDiagnostics();
        }

        wifiConnecting = false;
        wifiWasConnected = true;
        return;
    }

    if (wifiWasConnected) {
        Serial.println("[WIFI] Conexao perdida.");
        Serial.print("[WIFI] Status atual: ");
        Serial.println(wifiStatusToText(status));
        wifiWasConnected = false;
    }

    if (wifiConnecting) {
        if (millis() - lastWiFiAttempt >= WIFI_CONNECT_TIMEOUT) {
            Serial.println("[WIFI] Timeout de conexao. Nova tentativa sera feita depois.");
            Serial.print("[WIFI] Status apos timeout: ");
            Serial.println(wifiStatusToText(WiFi.status()));

            WiFi.disconnect(false);
            delay(300);

            wifiConnecting = false;
            lastWiFiAttempt = millis();
        }
        return;
    }

    if (millis() - lastWiFiAttempt >= WIFI_RETRY_INTERVAL) {
        startWiFiConnection();
    }
}

// ============================================================
// Leitura média do ADC
// ============================================================

int readAdcAverage(int pin, int samples = 25) {
    long sum = 0;

    for (int i = 0; i < samples; i++) {
        sum += analogRead(pin);
        delay(2);
    }

    return (int)(sum / samples);
}

// ============================================================
// Setup
// ============================================================

void setup() {
    Serial.begin(115200);
    delay(1000);

    analogReadResolution(12);
    analogSetPinAttenuation(PIN_PRESSURE_ADC, ADC_11db);

    Serial.println();
    Serial.println("=======================================");
    Serial.println("ESP32 + BMP180 SIMULADO POR POTENCIOMETRO");
    Serial.println("Entrada: GPIO34 | Escala: 0 a 3,3 V");
    Serial.println("=======================================");

    Serial.print("[CONFIG] Endpoint: ");
    Serial.print(SERVER_URL);
    Serial.println("/api/device.php");

    startWiFiConnection();
}

// ============================================================
// Loop principal
// ============================================================

void loop() {
    maintainWiFi();

    int adcValue = readAdcAverage(PIN_PRESSURE_ADC);
    adcValue = constrain(adcValue, 0, 4095);

    float pressureVoltage = ((float)adcValue / ADC_MAX) * VREF;
    float pressurePercent = (pressureVoltage / VREF) * 100.0;

    Serial.println("---------------------------------------");
    Serial.print("[ADC] GPIO34: ");
    Serial.println(adcValue);

    Serial.print("[PRESSAO SIMULADA] Tensao: ");
    Serial.print(pressureVoltage, 3);
    Serial.println(" V");

    Serial.print("[PRESSAO SIMULADA] Percentual: ");
    Serial.print(pressurePercent, 1);
    Serial.println(" %");

    if (millis() - lastSend >= SEND_INTERVAL) {
        lastSend = millis();

        if (WiFi.status() == WL_CONNECTED) {
            sendDataToServer(adcValue, pressureVoltage, pressurePercent);
        } else {
            Serial.println("[ENVIO] Cancelado: ESP32 sem Wi-Fi.");
            Serial.print("[ENVIO] Status Wi-Fi: ");
            Serial.println(wifiStatusToText(WiFi.status()));
        }
    }

    delay(500);
}

// ============================================================
// Envio HTTP
// ============================================================

void sendDataToServer(int adcValue, float pressureVoltage, float pressurePercent) {
    if (WiFi.status() != WL_CONNECTED) {
        Serial.println("[HTTP] ERRO: Wi-Fi nao conectado.");
        return;
    }

    HTTPClient http;
    String url = String(SERVER_URL) + "/api/device.php";

    StaticJsonDocument<384> payload;

    payload["device_id"] = DEVICE_ID;

    // Campos principais do projeto BMP180 simulado
    payload["pressure_adc"] = adcValue;
    payload["pressure_voltage"] = pressureVoltage;
    payload["pressure_v"] = pressureVoltage;
    payload["pressure_percent"] = pressurePercent;

    // Campos de compatibilidade e diagnóstico
    payload["adc"] = adcValue;
    payload["gpio34"] = adcValue;
    payload["voltage"] = pressureVoltage;

    String body;
    serializeJson(payload, body);

    Serial.println();
    Serial.println("========== ENVIO HTTP ==========");
    Serial.print("[HTTP] URL: ");
    Serial.println(url);
    Serial.print("[HTTP] JSON enviado: ");
    Serial.println(body);

    bool beginOk = http.begin(url);

    if (!beginOk) {
        Serial.println("[HTTP] ERRO: http.begin() falhou.");
        Serial.println("[HTTP] Verifique a URL. Nao use localhost no ESP32.");
        Serial.println("================================");
        return;
    }

    http.addHeader("Content-Type", "application/json");
    http.setTimeout(8000);

    int httpCode = http.POST(body);

    Serial.print("[HTTP] Codigo retornado: ");
    Serial.println(httpCode);

    if (httpCode > 0) {
        String response = http.getString();
        Serial.print("[HTTP] Resposta do servidor: ");
        Serial.println(response);

        if (httpCode == 200) {
            Serial.println("[HTTP] SUCESSO: dados enviados ao site.");
        } else if (httpCode == 404) {
            Serial.println("[HTTP] ERRO 404: /api/device.php nao encontrado.");
        } else if (httpCode == 500) {
            Serial.println("[HTTP] ERRO 500: falha no PHP ou no banco de dados.");
        }
    } else {
        Serial.println("[HTTP] ERRO: falha ao conectar ao servidor.");
        Serial.print("[HTTP] Descricao: ");
        Serial.println(HTTPClient::errorToString(httpCode));
    }

    http.end();
    Serial.println("================================");
    Serial.println();
}
