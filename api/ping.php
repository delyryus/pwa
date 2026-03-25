<?php
/**
 * api/ping.php
 * Endpoint simple para verificar conectividad
 */

header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');

echo json_encode([
    'success' => true,
    'timestamp' => time(),
    'status' => 'online'
]);