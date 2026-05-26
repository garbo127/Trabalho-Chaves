// ============================================================
// esp32_bmp180_simulado_pot_gpio34_leds.ino
//
// ESP32 + Potenciômetro simulando BMP180 + PHP/MySQL
//
// Função:
//   - Ler potenciômetro na entrada analógica GPIO 34
//   - Converter ADC para tensão de 0 a 3,3 V
//   - Converter tensão para faixa simulada do BMP180: 30000 a 110000 Pa
//   - Acionar LED vermelho no GPIO 5 se pressão < 100000 Pa
//   - Acionar LED verde no GPIO 4 se pressão >= 100000 Pa
//   - Enviar dados ao servidor PHP por HTTP POST em JSON
//
// Ligação do potenciômetro:
//   3V3    -> terminal lateral do potenciômetro
//   GND    -> outro terminal lateral do potenciômetro
//   GPIO34 -> terminal central do potenciômetro
//
// Ligações dos LEDs:
//   GPIO5 -> resistor -> LED vermelho -> GND
//   GPIO4 -> resistor -> LED verde    -> GND
//
// Bibliotecas:
//   - WiFi
//   - HTTPClient
//   - ArduinoJson
// ============================================================

#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>

// ------------------------------------------------------------
// Configuração Wi-Fi
// ------------------------------------------------------------

const char* WIFI_SSID     = "rafael";
const char* WIFI_PASSWORD = "rafa121003";

// Para Wokwi, use:
// const char* WIFI_SSID     = "Wokwi-GUEST";
// const char* WIFI_PASSWORD = "";

// ------------------------------------------------------------
// Configuração do servidor
// ------------------------------------------------------------

const char* SERVER_URL = "http://52.73.98.101/bmp180";
const char* DEVICE_ID  = "esp32-01";

// Endpoint usado:
// http://56.124.102.67/chaves/api/device.php

// ------------------------------------------------------------
// Pinos
// ------------------------------------------------------------

#define PIN_PRESSURE_ADC 34
#define PIN_LED_RED       5
#define PIN_LED_GREEN     4

// ------------------------------------------------------------
// Parâmetros ADC e escala simulada BMP180
// ------------------------------------------------------------

const float VREF = 3.3;
const float ADC_MAX = 4095.0;

// Faixa típica de trabalho usada para simulação do BMP180
const float BMP_PRESSURE_MIN_PA = 30000.0;
const float BMP_PRESSURE_MAX_PA = 110000.0;

// Limite solicitado para acionamento dos LEDs
const float PRESSURE_LIMIT_PA = 100000.0;

// ------------------------------------------------------------
// Temporizações
// ------------------------------------------------------------

const unsigned long SEND_INTERVAL = 2000;          // envio a cada 2 s
const unsigned long WIFI_RETRY_INTERVAL = 10000;   // tenta reconectar a cada 10 s
const unsigned long WIFI_CONNECT_TIMEOUT = 15000;  // timeout de conexão em 15 s

unsigned long lastSend = 0;
unsigned long lastWiFiAttempt = 0;

bool wifiConnecting = false;
bool wifiWasConnected = false;

int ledRedState = 0;
int ledGreenState = 0;

// Protótipos para compatibilidade com .cpp puro
const char* wifiStatusToText(wl_status_t status);
void printWiFiDiagnostics();
void startWiFiConnection();
void maintainWiFi();
int readAdcAverage(int pin, int samples = 30);
float adcToVoltage(int adcValue);
float voltageToPressurePa(float voltage);
void updateLeds(float pressurePa);
void sendDataToServer(int pressureAdc, float pressureVoltage, float pressurePercent, float pressurePa, float pressureHpa, int ledRed, int ledGreen);

// ============================================================
// Conversão do status Wi-Fi para texto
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
            return "WL_CONNECT_FAILED - falha na conexao";
        case WL_CONNECTION_LOST:
            return "WL_CONNECTION_LOST - conexao perdida";
        case WL_DISCONNECTED:
            return "WL_DISCONNECTED - desconectado";
        default:
            return "STATUS_DESCONHECIDO";
    }
}

// ============================================================
// Diagnóstico Wi-Fi
// ============================================================

void printWiFiDiagnostics() {
    Serial.println();
    Serial.println("========== DIAGNOSTICO WI-FI ==========");

    Serial.print("SSID configurado: ");
    Serial.println(WIFI_SSID);

    Serial.print("Status Wi-Fi: ");
    Serial.println(wifiStatusToText(WiFi.status()));

    if (WiFi.status() == WL_CONNECTED) {
        Serial.print("IP local do ESP32: ");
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
    Serial.println();
}

// ============================================================
// Inicia conexão Wi-Fi
// ============================================================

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

// ============================================================
// Mantém conexão Wi-Fi sem repetir WiFi.begin indevidamente
// ============================================================

void maintainWiFi() {
    wl_status_t status = WiFi.status();

    if (status == WL_CONNECTED) {
        if (!wifiWasConnected) {
            Serial.println();
            Serial.println("[WIFI] Conectado com sucesso.");
            printWiFiDiagnostics();
        }

        wifiConnecting = false;
        wifiWasConnected = true;
        return;
    }

    if (wifiWasConnected) {
        Serial.println();
        Serial.println("[WIFI] Conexao perdida.");
        Serial.print("[WIFI] Status atual: ");
        Serial.println(wifiStatusToText(status));

        wifiWasConnected = false;
    }

    if (wifiConnecting) {
        if (millis() - lastWiFiAttempt >= WIFI_CONNECT_TIMEOUT) {
            Serial.println();
            Serial.println("[WIFI] Timeout de conexao.");
            Serial.print("[WIFI] Status apos timeout: ");
            Serial.println(wifiStatusToText(WiFi.status()));

            WiFi.disconnect(false);
            delay(300);

            wifiConnecting = false;
            lastWiFiAttempt = millis();

            Serial.println("[WIFI] Nova tentativa sera feita posteriormente.");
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

int readAdcAverage(int pin, int samples) {
    long sum = 0;

    for (int i = 0; i < samples; i++) {
        sum += analogRead(pin);
        delay(2);
    }

    return sum / samples;
}

// ============================================================
// Conversões
// ============================================================

float adcToVoltage(int adcValue) {
    return (adcValue / ADC_MAX) * VREF;
}

float voltageToPressurePa(float voltage) {
    float ratio = voltage / VREF;

    if (ratio < 0.0) ratio = 0.0;
    if (ratio > 1.0) ratio = 1.0;

    return BMP_PRESSURE_MIN_PA + ratio * (BMP_PRESSURE_MAX_PA - BMP_PRESSURE_MIN_PA);
}

void updateLeds(float pressurePa) {
    if (pressurePa < PRESSURE_LIMIT_PA) {
        ledRedState = 1;
        ledGreenState = 0;
    } else {
        ledRedState = 0;
        ledGreenState = 1;
    }

    digitalWrite(PIN_LED_RED, ledRedState ? HIGH : LOW);
    digitalWrite(PIN_LED_GREEN, ledGreenState ? HIGH : LOW);
}

// ============================================================
// Setup
// ============================================================

void setup() {
    Serial.begin(115200);
    delay(1000);

    pinMode(PIN_LED_RED, OUTPUT);
    pinMode(PIN_LED_GREEN, OUTPUT);

    digitalWrite(PIN_LED_RED, LOW);
    digitalWrite(PIN_LED_GREEN, LOW);

    analogReadResolution(12);
    analogSetPinAttenuation(PIN_PRESSURE_ADC, ADC_11db);

    Serial.println();
    Serial.println("=======================================");
    Serial.println("ESP32 + POTENCIOMETRO GPIO34");
    Serial.println("SIMULACAO BMP180 - PRESSAO EM Pa");
    Serial.println("Faixa simulada: 30000 a 110000 Pa");
    Serial.println("LED vermelho GPIO5: P < 100000 Pa");
    Serial.println("LED verde GPIO4:    P >= 100000 Pa");
    Serial.println("=======================================");

    Serial.print("[CONFIG] SERVER_URL: ");
    Serial.println(SERVER_URL);

    Serial.print("[CONFIG] Endpoint final: ");
    Serial.print(SERVER_URL);
    Serial.println("/api/device.php");

    startWiFiConnection();
}

// ============================================================
// Loop principal
// ============================================================

void loop() {
    maintainWiFi();

    int pressureAdc = readAdcAverage(PIN_PRESSURE_ADC);

    float pressureVoltage = adcToVoltage(pressureAdc);
    float pressurePercent = (pressureVoltage / VREF) * 100.0;
    float pressurePa = voltageToPressurePa(pressureVoltage);
    float pressureHpa = pressurePa / 100.0;

    updateLeds(pressurePa);

    Serial.println("---------------------------------------");
    Serial.print("[ADC] GPIO 34: ");
    Serial.println(pressureAdc);

    Serial.print("[PRESSAO SIMULADA] Tensao: ");
    Serial.print(pressureVoltage, 3);
    Serial.println(" V");

    Serial.print("[PRESSAO SIMULADA] Percentual da faixa: ");
    Serial.print(pressurePercent, 1);
    Serial.println(" %");

    Serial.print("[PRESSAO SIMULADA] Pressao: ");
    Serial.print(pressurePa, 2);
    Serial.println(" Pa");

    Serial.print("[PRESSAO SIMULADA] Pressao: ");
    Serial.print(pressureHpa, 2);
    Serial.println(" hPa");

    Serial.print("[SAIDA] LED vermelho GPIO 5: ");
    Serial.println(ledRedState ? "LIGADO" : "DESLIGADO");

    Serial.print("[SAIDA] LED verde GPIO 4: ");
    Serial.println(ledGreenState ? "LIGADO" : "DESLIGADO");

    if (millis() - lastSend >= SEND_INTERVAL) {
        lastSend = millis();

        if (WiFi.status() == WL_CONNECTED) {
            sendDataToServer(
                pressureAdc,
                pressureVoltage,
                pressurePercent,
                pressurePa,
                pressureHpa,
                ledRedState,
                ledGreenState
            );
        } else {
            Serial.println();
            Serial.println("[ENVIO] Cancelado: ESP32 sem Wi-Fi.");
            Serial.print("[ENVIO] Status Wi-Fi: ");
            Serial.println(wifiStatusToText(WiFi.status()));
        }
    }

    delay(500);
}

// ============================================================
// Envio HTTP para o servidor PHP
// ============================================================

void sendDataToServer(
    int pressureAdc,
    float pressureVoltage,
    float pressurePercent,
    float pressurePa,
    float pressureHpa,
    int ledRed,
    int ledGreen
) {
    if (WiFi.status() != WL_CONNECTED) {
        Serial.println("[HTTP] ERRO: Wi-Fi nao conectado.");
        return;
    }

    HTTPClient http;

    String url = String(SERVER_URL) + "/api/device.php";

    StaticJsonDocument<768> payload;

    payload["device_id"] = DEVICE_ID;

    // Entrada analógica
    payload["pressure_adc"] = pressureAdc;
    payload["pressure_voltage"] = pressureVoltage;
    payload["pressure_percent"] = pressurePercent;
    payload["adc"] = pressureAdc;
    payload["gpio34"] = pressureAdc;
    payload["voltage"] = pressureVoltage;

    // Grandeza simulada do BMP180
    payload["pressure_pa"] = pressurePa;
    payload["pressure_hpa"] = pressureHpa;

    // Saídas digitais
    payload["led_red"] = ledRed;
    payload["led_green"] = ledGreen;

    String body;
    serializeJson(payload, body);

    Serial.println();
    Serial.println("========== ENVIO HTTP ==========");

    Serial.print("[HTTP] URL: ");
    Serial.println(url);

    Serial.print("[HTTP] JSON enviado: ");
    Serial.println(body);

    Serial.println("[HTTP] Iniciando conexao com o servidor...");

    bool beginOk = http.begin(url);

    if (!beginOk) {
        Serial.println("[HTTP] ERRO: http.begin() falhou.");
        Serial.println("[HTTP] Verifique se SERVER_URL esta correto.");
        Serial.println("[HTTP] Nao use localhost no ESP32.");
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
            Serial.println("[HTTP] ERRO 404: /chaves/api/device.php nao encontrado.");
        } else if (httpCode == 500) {
            Serial.println("[HTTP] ERRO 500: erro interno no PHP ou no banco de dados.");
        } else if (httpCode == 403) {
            Serial.println("[HTTP] ERRO 403: acesso negado pelo servidor.");
        } else {
            Serial.println("[HTTP] AVISO: servidor respondeu, mas nao retornou HTTP 200.");
        }

    } else {
        Serial.println("[HTTP] ERRO: falha ao conectar ao servidor.");
        Serial.print("[HTTP] Descricao: ");
        Serial.println(HTTPClient::errorToString(httpCode));

        Serial.println("[DIAGNOSTICO] Possiveis causas:");
        Serial.println("  1. SERVER_URL incorreto.");
        Serial.println("  2. Uso indevido de localhost.");
        Serial.println("  3. Servidor Apache desligado.");
        Serial.println("  4. Porta 80 bloqueada.");
        Serial.println("  5. ESP32 e servidor em redes diferentes.");
        Serial.println("  6. API /chaves/api/device.php inexistente.");
    }

    http.end();

    Serial.println("================================");
    Serial.println();
}

// ============================================================
// Observações:
//
// 1. GPIO 34 é somente entrada e é adequado para leitura ADC.
//
// 2. O potenciômetro deve estar ligado entre 3V3 e GND,
//    com o terminal central conectado ao GPIO 34.
//
// 3. A tensão no GPIO 34 nunca deve ultrapassar 3,3 V.
//
// 4. Conversão usada:
//      ADC 0    -> 0,0 V -> 30000 Pa
//      ADC 4095 -> 3,3 V -> 110000 Pa
//
// 5. Lógica dos LEDs:
//      Pressão < 100000 Pa  -> LED vermelho GPIO 5 ligado
//      Pressão >= 100000 Pa -> LED verde GPIO 4 ligado
//
// ============================================================
