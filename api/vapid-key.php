<?php
/**
 * api/vapid-key.php
 * Devuelve la clave pública VAPID para el cliente
 */

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/Database.php';

$db = Database::getInstance();

// Intentar obtener de la tabla pwa_config
$publicKey = null;
$pushEnabled = true;

try {
    // Verificar tabla
    $result = $db->fetchOne("SELECT clave, valor FROM pwa_config WHERE clave = 'vapid_public_key' LIMIT 1");
    if ($result && !empty($result['valor'])) {
        $publicKey = trim($result['valor']);
    }
    
    // Verificar si push está habilitado
    $enabledResult = $db->fetchOne("SELECT valor FROM pwa_config WHERE clave = 'push_enabled' LIMIT 1");
    if ($enabledResult) {
        $pushEnabled = $enabledResult['valor'] === '1' || $enabledResult['valor'] === 1;
    }
} catch (Exception $e) {
    error_log('Error en vapid-key.php: ' . $e->getMessage());
}

// Fallback a constante si existe
if (!$publicKey && defined('VAPID_PUBLIC_KEY')) {
    $publicKey = VAPID_PUBLIC_KEY;
}

// Validar que la clave public tiene contenido
if (!$publicKey || strlen($publicKey) < 50) {
    http_response_code(200);
    echo json_encode([
        'success' => false,
        'error' => 'VAPID key not configured or incomplete',
        'publicKey' => null,
        'debug' => [
            'key_length' => strlen($publicKey ?? ''),
            'push_enabled' => $pushEnabled
        ]
    ]);
    error_log('VAPID key incomplete: length=' . strlen($publicKey ?? ''));
    exit;
}

if (!$pushEnabled) {
    http_response_code(200);
    echo json_encode([
        'success' => false,
        'error' => 'Push notifications disabled',
        'publicKey' => null
    ]);
    exit;
}

// Devolver clave completa
http_response_code(200);
echo json_encode([
    'success' => true,
    'publicKey' => $publicKey,
    'length' => strlen($publicKey)
]);
?>