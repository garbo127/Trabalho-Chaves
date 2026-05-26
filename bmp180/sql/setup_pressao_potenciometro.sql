-- ============================================================
-- Setup limpo para projeto ESP32 + BMP180 simulado por potenciômetro
-- Escala de pressão simulada: 0 a 3,3 V
-- ============================================================

CREATE DATABASE IF NOT EXISTS projeto_chaves
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE projeto_chaves;

DROP TABLE IF EXISTS iot_readings;
DROP TABLE IF EXISTS iot_devices;

CREATE TABLE iot_devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(64) NOT NULL UNIQUE,
    pressure_adc INT NOT NULL DEFAULT 0,
    pressure_voltage DECIMAL(5,3) NOT NULL DEFAULT 0.000,
    pressure_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    last_seen DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_device_id (device_id),
    INDEX idx_last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE iot_readings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(64) NOT NULL,
    pressure_adc INT NOT NULL DEFAULT 0,
    pressure_voltage DECIMAL(5,3) NOT NULL DEFAULT 0.000,
    pressure_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_device_id (device_id),
    INDEX idx_created_at (created_at),
    CONSTRAINT fk_iot_readings_device
        FOREIGN KEY (device_id) REFERENCES iot_devices(device_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO iot_devices (
    device_id,
    pressure_adc,
    pressure_voltage,
    pressure_percent,
    last_seen
) VALUES (
    'esp32-01',
    0,
    0.000,
    0.00,
    NULL
);
