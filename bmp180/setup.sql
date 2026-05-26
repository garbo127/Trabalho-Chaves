-- ============================================================
-- setup_bmp180_pressao_simulada.sql
-- Projeto: ESP32 + Potenciômetro simulando BMP180
-- Leitura analógica no GPIO 34
-- Faixa simulada: 30000 a 110000 Pa
-- Limite dos LEDs: 100000 Pa
-- Banco: projeto_chaves
-- ============================================================

CREATE DATABASE IF NOT EXISTS projeto_chaves
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE projeto_chaves;

-- ============================================================
-- ATENÇÃO:
-- Este script recria as tabelas IoT do projeto.
-- Ele apaga os dados existentes em iot_readings e iot_devices.
-- ============================================================

DROP TABLE IF EXISTS iot_readings;
DROP TABLE IF EXISTS iot_devices;

-- ============================================================
-- Tabela: iot_devices
-- Guarda o último estado recebido do ESP32
-- ============================================================

CREATE TABLE iot_devices (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    device_id           VARCHAR(64) NOT NULL UNIQUE,

    pressure_adc        INT NOT NULL DEFAULT 0,
    pressure_voltage    DECIMAL(6,3) NOT NULL DEFAULT 0.000,
    pressure_percent    DECIMAL(6,2) NOT NULL DEFAULT 0.00,

    pressure_pa         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    pressure_hpa        DECIMAL(8,2) NOT NULL DEFAULT 0.00,

    gpio34              INT NOT NULL DEFAULT 0,
    voltage             DECIMAL(6,3) NOT NULL DEFAULT 0.000,

    led_red             TINYINT(1) NOT NULL DEFAULT 0,
    led_green           TINYINT(1) NOT NULL DEFAULT 0,

    last_seen           DATETIME DEFAULT NULL,

    created_at          DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_device_id          (device_id),
    INDEX idx_last_seen          (last_seen),
    INDEX idx_pressure_pa        (pressure_pa),
    INDEX idx_pressure_voltage   (pressure_voltage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Tabela: iot_readings
-- Guarda o histórico de leituras para o gráfico
-- ============================================================

CREATE TABLE iot_readings (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    device_id           VARCHAR(64) NOT NULL,

    pressure_adc        INT NOT NULL DEFAULT 0,
    pressure_voltage    DECIMAL(6,3) NOT NULL DEFAULT 0.000,
    pressure_percent    DECIMAL(6,2) NOT NULL DEFAULT 0.00,

    pressure_pa         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    pressure_hpa        DECIMAL(8,2) NOT NULL DEFAULT 0.00,

    gpio34              INT NOT NULL DEFAULT 0,
    voltage             DECIMAL(6,3) NOT NULL DEFAULT 0.000,

    led_red             TINYINT(1) NOT NULL DEFAULT 0,
    led_green           TINYINT(1) NOT NULL DEFAULT 0,

    created_at          DATETIME DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_device_id          (device_id),
    INDEX idx_created_at         (created_at),
    INDEX idx_pressure_pa        (pressure_pa),
    INDEX idx_pressure_voltage   (pressure_voltage),

    CONSTRAINT fk_iot_readings_device
        FOREIGN KEY (device_id) REFERENCES iot_devices(device_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Dispositivo padrão
-- ============================================================

INSERT INTO iot_devices (
    device_id,
    pressure_adc,
    pressure_voltage,
    pressure_percent,
    pressure_pa,
    pressure_hpa,
    gpio34,
    voltage,
    led_red,
    led_green,
    last_seen
) VALUES (
    'esp32-01',
    0,
    0.000,
    0.00,
    30000.00,
    300.00,
    0,
    0.000,
    1,
    0,
    NULL
);
