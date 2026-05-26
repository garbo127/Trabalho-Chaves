<?php
// ============================================================
// api/device.php — API para BMP180 simulado por potenciômetro
// Projeto: ESP32 + ADC GPIO34 + PHP + MySQL
// Escala simulada: 30000 a 110000 Pa
// Lógica de saída:
//   LED vermelho GPIO 5: pressão < 100000 Pa
//   LED verde GPIO 4:    pressão >= 100000 Pa
// ============================================================

require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

const BMP_PRESSURE_MIN_PA = 30000.0;
const BMP_PRESSURE_MAX_PA = 110000.0;
const PRESSURE_LIMIT_PA   = 100000.0;
const ADC_MAX_VALUE       = 4095.0;
const VREF                = 3.3;

$pdo = getConnection();

function jsonResponse(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function asFloat($value, float $default = 0.0): float {
    if ($value === null || $value === '') {
        return $default;
    }
    return is_numeric($value) ? (float)$value : $default;
}

function asInt($value, int $default = 0): int {
    if ($value === null || $value === '') {
        return $default;
    }
    return is_numeric($value) ? (int)$value : $default;
}

function clampFloat(float $value, float $min, float $max): float {
    return max($min, min($max, $value));
}

function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
           FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = ?
            AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);

    if ((int)$stmt->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

function ensureSchema(PDO $pdo): void {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS iot_devices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            device_id VARCHAR(64) NOT NULL UNIQUE,
            pressure_adc INT NOT NULL DEFAULT 0,
            pressure_voltage DECIMAL(6,3) NOT NULL DEFAULT 0.000,
            pressure_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            pressure_pa DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            pressure_hpa DECIMAL(8,2) NOT NULL DEFAULT 0.00,
            gpio34 INT NOT NULL DEFAULT 0,
            voltage DECIMAL(6,3) NOT NULL DEFAULT 0.000,
            led_red TINYINT(1) NOT NULL DEFAULT 0,
            led_green TINYINT(1) NOT NULL DEFAULT 0,
            last_seen DATETIME DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_device_id (device_id),
            INDEX idx_last_seen (last_seen),
            INDEX idx_pressure_pa (pressure_pa)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS iot_readings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            device_id VARCHAR(64) NOT NULL,
            pressure_adc INT NOT NULL DEFAULT 0,
            pressure_voltage DECIMAL(6,3) NOT NULL DEFAULT 0.000,
            pressure_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            pressure_pa DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            pressure_hpa DECIMAL(8,2) NOT NULL DEFAULT 0.00,
            gpio34 INT NOT NULL DEFAULT 0,
            voltage DECIMAL(6,3) NOT NULL DEFAULT 0.000,
            led_red TINYINT(1) NOT NULL DEFAULT 0,
            led_green TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_device_id (device_id),
            INDEX idx_created_at (created_at),
            INDEX idx_pressure_pa (pressure_pa)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $columns = [
        ['iot_devices',  'pressure_adc',     'INT NOT NULL DEFAULT 0'],
        ['iot_devices',  'pressure_voltage', 'DECIMAL(6,3) NOT NULL DEFAULT 0.000'],
        ['iot_devices',  'pressure_percent', 'DECIMAL(6,2) NOT NULL DEFAULT 0.00'],
        ['iot_devices',  'pressure_pa',      'DECIMAL(10,2) NOT NULL DEFAULT 0.00'],
        ['iot_devices',  'pressure_hpa',     'DECIMAL(8,2) NOT NULL DEFAULT 0.00'],
        ['iot_devices',  'gpio34',           'INT NOT NULL DEFAULT 0'],
        ['iot_devices',  'voltage',          'DECIMAL(6,3) NOT NULL DEFAULT 0.000'],
        ['iot_devices',  'led_red',          'TINYINT(1) NOT NULL DEFAULT 0'],
        ['iot_devices',  'led_green',        'TINYINT(1) NOT NULL DEFAULT 0'],
        ['iot_readings', 'pressure_adc',     'INT NOT NULL DEFAULT 0'],
        ['iot_readings', 'pressure_voltage', 'DECIMAL(6,3) NOT NULL DEFAULT 0.000'],
        ['iot_readings', 'pressure_percent', 'DECIMAL(6,2) NOT NULL DEFAULT 0.00'],
        ['iot_readings', 'pressure_pa',      'DECIMAL(10,2) NOT NULL DEFAULT 0.00'],
        ['iot_readings', 'pressure_hpa',     'DECIMAL(8,2) NOT NULL DEFAULT 0.00'],
        ['iot_readings', 'gpio34',           'INT NOT NULL DEFAULT 0'],
        ['iot_readings', 'voltage',          'DECIMAL(6,3) NOT NULL DEFAULT 0.000'],
        ['iot_readings', 'led_red',          'TINYINT(1) NOT NULL DEFAULT 0'],
        ['iot_readings', 'led_green',        'TINYINT(1) NOT NULL DEFAULT 0']
    ];

    foreach ($columns as [$table, $column, $definition]) {
        addColumnIfMissing($pdo, $table, $column, $definition);
    }
}

function normalizeReading(array $data): array {
    $pressureAdc = asInt($data['pressure_adc'] ?? $data['adc'] ?? $data['gpio34'] ?? $data['pressure_raw'] ?? 0);
    $pressureAdc = max(0, min(4095, $pressureAdc));

    $pressureVoltage = asFloat($data['pressure_voltage'] ?? $data['pressure_v'] ?? $data['voltage'] ?? null, NAN);
    if (!is_finite($pressureVoltage)) {
        $pressureVoltage = ($pressureAdc / ADC_MAX_VALUE) * VREF;
    }
    $pressureVoltage = clampFloat($pressureVoltage, 0.0, VREF);

    $pressurePercent = asFloat($data['pressure_percent'] ?? null, NAN);
    if (!is_finite($pressurePercent)) {
        $pressurePercent = ($pressureVoltage / VREF) * 100.0;
    }
    $pressurePercent = clampFloat($pressurePercent, 0.0, 100.0);

    $pressurePa = asFloat($data['pressure_pa'] ?? $data['pressure'] ?? null, NAN);
    if (!is_finite($pressurePa)) {
        $pressurePa = BMP_PRESSURE_MIN_PA + ($pressurePercent / 100.0) * (BMP_PRESSURE_MAX_PA - BMP_PRESSURE_MIN_PA);
    }
    $pressurePa = clampFloat($pressurePa, BMP_PRESSURE_MIN_PA, BMP_PRESSURE_MAX_PA);

    $pressureHpa = $pressurePa / 100.0;

    $ledRed = $pressurePa < PRESSURE_LIMIT_PA ? 1 : 0;
    $ledGreen = $pressurePa >= PRESSURE_LIMIT_PA ? 1 : 0;

    return [
        'pressure_adc' => $pressureAdc,
        'pressure_voltage' => $pressureVoltage,
        'pressure_percent' => $pressurePercent,
        'pressure_pa' => $pressurePa,
        'pressure_hpa' => $pressureHpa,
        'gpio34' => $pressureAdc,
        'voltage' => $pressureVoltage,
        'led_red' => $ledRed,
        'led_green' => $ledGreen
    ];
}

try {
    ensureSchema($pdo);
} catch (Throwable $e) {
    jsonResponse([
        'status' => 'error',
        'error' => 'Falha ao preparar as tabelas IoT: ' . $e->getMessage()
    ], 500);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $deviceId = trim((string)($_GET['device_id'] ?? 'esp32-01'));

    $stmt = $pdo->prepare(
        'SELECT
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
            last_seen,
            IF(last_seen IS NOT NULL AND TIMESTAMPDIFF(SECOND, last_seen, NOW()) <= 30, 1, 0) AS online
         FROM iot_devices
         WHERE device_id = ?
         LIMIT 1'
    );
    $stmt->execute([$deviceId]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$device) {
        jsonResponse([
            'status' => 'ok',
            'device_id' => $deviceId,
            'online' => false,
            'pressure_adc' => 0,
            'adc' => 0,
            'gpio34' => 0,
            'pressure_voltage' => 0.000,
            'pressure_v' => 0.000,
            'voltage' => 0.000,
            'pressure_percent' => 0.00,
            'pressure_pa' => 0.00,
            'pressure_hpa' => 0.00,
            'led_red' => 0,
            'led_green' => 0,
            'pressure_limit_pa' => PRESSURE_LIMIT_PA,
            'bmp_pressure_min_pa' => BMP_PRESSURE_MIN_PA,
            'bmp_pressure_max_pa' => BMP_PRESSURE_MAX_PA,
            'history' => []
        ]);
    }

    $histStmt = $pdo->prepare(
        'SELECT
            pressure_adc,
            pressure_voltage,
            pressure_percent,
            pressure_pa,
            pressure_hpa,
            gpio34,
            voltage,
            led_red,
            led_green,
            created_at
         FROM iot_readings
         WHERE device_id = ?
         ORDER BY created_at DESC, id DESC
         LIMIT 80'
    );
    $histStmt->execute([$deviceId]);
    $history = array_reverse($histStmt->fetchAll(PDO::FETCH_ASSOC));

    jsonResponse([
        'status' => 'ok',
        'device_id' => $device['device_id'],
        'online' => (bool)$device['online'],
        'pressure_adc' => asInt($device['pressure_adc']),
        'adc' => asInt($device['pressure_adc']),
        'gpio34' => asInt($device['gpio34'] ?? $device['pressure_adc']),
        'pressure_voltage' => asFloat($device['pressure_voltage']),
        'pressure_v' => asFloat($device['pressure_voltage']),
        'voltage' => asFloat($device['voltage'] ?? $device['pressure_voltage']),
        'pressure_percent' => asFloat($device['pressure_percent']),
        'pressure_pa' => asFloat($device['pressure_pa']),
        'pressure_hpa' => asFloat($device['pressure_hpa']),
        'led_red' => asInt($device['led_red']),
        'led_green' => asInt($device['led_green']),
        'last_seen' => $device['last_seen'],
        'pressure_limit_pa' => PRESSURE_LIMIT_PA,
        'bmp_pressure_min_pa' => BMP_PRESSURE_MIN_PA,
        'bmp_pressure_max_pa' => BMP_PRESSURE_MAX_PA,
        'history' => array_map(function ($row) {
            return [
                'pressure_adc' => asInt($row['pressure_adc']),
                'adc' => asInt($row['pressure_adc']),
                'gpio34' => asInt($row['gpio34'] ?? $row['pressure_adc']),
                'pressure_voltage' => asFloat($row['pressure_voltage']),
                'pressure_v' => asFloat($row['pressure_voltage']),
                'voltage' => asFloat($row['voltage'] ?? $row['pressure_voltage']),
                'pressure_percent' => asFloat($row['pressure_percent']),
                'pressure_pa' => asFloat($row['pressure_pa']),
                'pressure_hpa' => asFloat($row['pressure_hpa']),
                'led_red' => asInt($row['led_red']),
                'led_green' => asInt($row['led_green']),
                'created_at' => $row['created_at']
            ];
        }, $history)
    ]);
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);

    if (!is_array($data)) {
        jsonResponse(['status' => 'error', 'error' => 'JSON inválido', 'raw' => $raw], 400);
    }

    $deviceId = trim((string)($data['device_id'] ?? 'esp32-01'));
    if ($deviceId === '') {
        jsonResponse(['status' => 'error', 'error' => 'device_id ausente'], 400);
    }

    $reading = normalizeReading($data);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'INSERT INTO iot_devices (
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
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
                pressure_adc = VALUES(pressure_adc),
                pressure_voltage = VALUES(pressure_voltage),
                pressure_percent = VALUES(pressure_percent),
                pressure_pa = VALUES(pressure_pa),
                pressure_hpa = VALUES(pressure_hpa),
                gpio34 = VALUES(gpio34),
                voltage = VALUES(voltage),
                led_red = VALUES(led_red),
                led_green = VALUES(led_green),
                last_seen = NOW(),
                updated_at = NOW()'
        );
        $stmt->execute([
            $deviceId,
            $reading['pressure_adc'],
            $reading['pressure_voltage'],
            $reading['pressure_percent'],
            $reading['pressure_pa'],
            $reading['pressure_hpa'],
            $reading['gpio34'],
            $reading['voltage'],
            $reading['led_red'],
            $reading['led_green']
        ]);

        $stmt = $pdo->prepare(
            'INSERT INTO iot_readings (
                device_id,
                pressure_adc,
                pressure_voltage,
                pressure_percent,
                pressure_pa,
                pressure_hpa,
                gpio34,
                voltage,
                led_red,
                led_green
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $deviceId,
            $reading['pressure_adc'],
            $reading['pressure_voltage'],
            $reading['pressure_percent'],
            $reading['pressure_pa'],
            $reading['pressure_hpa'],
            $reading['gpio34'],
            $reading['voltage'],
            $reading['led_red'],
            $reading['led_green']
        ]);

        $pdo->commit();

        jsonResponse([
            'status' => 'ok',
            'message' => 'Leitura de pressão simulada armazenada com sucesso.',
            'device_id' => $deviceId,
            'pressure_adc' => $reading['pressure_adc'],
            'adc' => $reading['pressure_adc'],
            'gpio34' => $reading['gpio34'],
            'pressure_voltage' => round($reading['pressure_voltage'], 3),
            'pressure_v' => round($reading['pressure_voltage'], 3),
            'voltage' => round($reading['voltage'], 3),
            'pressure_percent' => round($reading['pressure_percent'], 2),
            'pressure_pa' => round($reading['pressure_pa'], 2),
            'pressure_hpa' => round($reading['pressure_hpa'], 2),
            'led_red' => $reading['led_red'],
            'led_green' => $reading['led_green'],
            'pressure_limit_pa' => PRESSURE_LIMIT_PA,
            'bmp_pressure_min_pa' => BMP_PRESSURE_MIN_PA,
            'bmp_pressure_max_pa' => BMP_PRESSURE_MAX_PA,
            'commands' => []
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['status' => 'error', 'error' => $e->getMessage()], 500);
    }
}

jsonResponse(['status' => 'error', 'error' => 'Método não permitido'], 405);
