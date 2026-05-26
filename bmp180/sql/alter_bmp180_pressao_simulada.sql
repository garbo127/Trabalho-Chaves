-- ============================================================
-- alter_bmp180_pressao_simulada.sql
-- Projeto: ESP32 + Potenciômetro simulando BMP180
-- Leitura analógica no GPIO 34
-- Faixa simulada: 30000 a 110000 Pa
-- Limite dos LEDs: 100000 Pa
-- Banco: projeto_chaves
--
-- Use este script para adaptar um banco existente sem apagar dados.
-- ============================================================

USE projeto_chaves;

-- ============================================================
-- Garante existência das tabelas principais, caso o banco esteja vazio
-- ============================================================

CREATE TABLE IF NOT EXISTS iot_devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(64) NOT NULL UNIQUE,
    last_seen DATETIME DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_device_id (device_id),
    INDEX idx_last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS iot_readings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id VARCHAR(64) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_device_id (device_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Procedimento auxiliar para adicionar coluna somente se não existir
-- ============================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS add_column_if_missing $$
CREATE PROCEDURE add_column_if_missing(
    IN p_table VARCHAR(64),
    IN p_column VARCHAR(64),
    IN p_definition VARCHAR(255)
)
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND COLUMN_NAME = p_column
    ) THEN
        SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END $$

DELIMITER ;

-- ============================================================
-- iot_devices
-- ============================================================

CALL add_column_if_missing('iot_devices', 'pressure_adc',     'INT NOT NULL DEFAULT 0');
CALL add_column_if_missing('iot_devices', 'pressure_voltage', 'DECIMAL(6,3) NOT NULL DEFAULT 0.000');
CALL add_column_if_missing('iot_devices', 'pressure_percent', 'DECIMAL(6,2) NOT NULL DEFAULT 0.00');
CALL add_column_if_missing('iot_devices', 'pressure_pa',      'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL add_column_if_missing('iot_devices', 'pressure_hpa',     'DECIMAL(8,2) NOT NULL DEFAULT 0.00');
CALL add_column_if_missing('iot_devices', 'gpio34',           'INT NOT NULL DEFAULT 0');
CALL add_column_if_missing('iot_devices', 'voltage',          'DECIMAL(6,3) NOT NULL DEFAULT 0.000');
CALL add_column_if_missing('iot_devices', 'led_red',          'TINYINT(1) NOT NULL DEFAULT 0');
CALL add_column_if_missing('iot_devices', 'led_green',        'TINYINT(1) NOT NULL DEFAULT 0');

-- ============================================================
-- iot_readings
-- ============================================================

CALL add_column_if_missing('iot_readings', 'pressure_adc',     'INT NOT NULL DEFAULT 0');
CALL add_column_if_missing('iot_readings', 'pressure_voltage', 'DECIMAL(6,3) NOT NULL DEFAULT 0.000');
CALL add_column_if_missing('iot_readings', 'pressure_percent', 'DECIMAL(6,2) NOT NULL DEFAULT 0.00');
CALL add_column_if_missing('iot_readings', 'pressure_pa',      'DECIMAL(10,2) NOT NULL DEFAULT 0.00');
CALL add_column_if_missing('iot_readings', 'pressure_hpa',     'DECIMAL(8,2) NOT NULL DEFAULT 0.00');
CALL add_column_if_missing('iot_readings', 'gpio34',           'INT NOT NULL DEFAULT 0');
CALL add_column_if_missing('iot_readings', 'voltage',          'DECIMAL(6,3) NOT NULL DEFAULT 0.000');
CALL add_column_if_missing('iot_readings', 'led_red',          'TINYINT(1) NOT NULL DEFAULT 0');
CALL add_column_if_missing('iot_readings', 'led_green',        'TINYINT(1) NOT NULL DEFAULT 0');

DROP PROCEDURE IF EXISTS add_column_if_missing;

-- ============================================================
-- Garante dispositivo padrão
-- ============================================================

INSERT INTO iot_devices (device_id, pressure_adc, pressure_voltage, pressure_percent, pressure_pa, pressure_hpa, gpio34, voltage, led_red, led_green, last_seen)
VALUES ('esp32-01', 0, 0.000, 0.00, 30000.00, 300.00, 0, 0.000, 1, 0, NULL)
ON DUPLICATE KEY UPDATE device_id = device_id;
