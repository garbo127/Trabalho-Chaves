<?php
// ============================================================
// api/command.php — endpoint mantido por compatibilidade
// Neste projeto os LEDs são controlados localmente pelo ESP32.
// ============================================================

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

echo json_encode([
    'status' => 'ignored',
    'message' => 'Projeto sem comando remoto. LEDs controlados localmente pela pressão simulada.',
    'commands' => []
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
