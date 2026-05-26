-- ============================================================
-- Migração para BMP180 simulado por potenciômetro
-- Escala de leitura: 0 a 3,3 V
-- Banco: projeto_chaves
-- ============================================================

USE projeto_chaves;

-- Execute somente as linhas das colunas que ainda não existirem.
-- Verificação:
-- DESCRIBE iot_devices;
-- DESCRIBE iot_readings;

ALTER TABLE iot_devices
ADD COLUMN pressure_adc INT NOT NULL DEFAULT 0;

ALTER TABLE iot_devices
ADD COLUMN pressure_voltage DECIMAL(5,3) NOT NULL DEFAULT 0.000;

ALTER TABLE iot_devices
ADD COLUMN pressure_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00;

ALTER TABLE iot_readings
ADD COLUMN pressure_adc INT NOT NULL DEFAULT 0;

ALTER TABLE iot_readings
ADD COLUMN pressure_voltage DECIMAL(5,3) NOT NULL DEFAULT 0.000;

ALTER TABLE iot_readings
ADD COLUMN pressure_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00;
