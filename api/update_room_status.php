<?php
/**
 * api/update_room_status.php
 * Endpoint para actualizar estado de housekeeping de habitaciones
 * Usa configuración desde base de datos (Config.php)
 * 
 * Métodos soportados: POST
 * 
 * Parámetros POST (JSON o form-data):
 *   - room_number (string|array) - Número(s) de habitación (requerido)
 *   - hk_status (string) - Nuevo estado HK: CL, DI, IP, PU, OO, OS (requerido)
 *   - fo_status (string) - Estado FO opcional: VAC, OCC
 */

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Solo POST permitido
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(array('success' => false, 'error' => 'Método no permitido. Use POST.'));
    exit;
}

require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../ops/soap_client.php';
require_once __DIR__ . '/../ops/build_update_housekeeping_room_status_xml.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(array('success' => false, 'error' => 'No autorizado'));
    exit;
}

$db = Database::getInstance();
$config = Config::getInstance();
$user = $auth->getUser();

// Parsear input (JSON o form-data)
$input = array();
$contentType = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';

if (strpos($contentType, 'application/json') !== false) {
    $rawInput = file_get_contents('php://input');
    $decoded = json_decode($rawInput, true);
    $input = is_array($decoded) ? $decoded : array();
} else {
    $input = $_POST;
}

// Obtener parámetros
$roomNumber = isset($input['room_number']) ? $input['room_number'] : 
              (isset($input['RoomNumber']) ? $input['RoomNumber'] : 
              (isset($input['room']) ? $input['room'] : ''));

$hkStatus = isset($input['hk_status']) ? $input['hk_status'] : 
            (isset($input['HKStatus']) ? $input['HKStatus'] : 
            (isset($input['status']) ? $input['status'] : ''));

if (empty($roomNumber)) {
    http_response_code(400);
    echo json_encode(array('success' => false, 'error' => 'room_number es requerido'));
    exit;
}

if (empty($hkStatus)) {
    http_response_code(400);
    echo json_encode(array('success' => false, 'error' => 'hk_status es requerido (valores válidos: CL, DI, IP, PU, OO, OS)'));
    exit;
}

// Validar estado HK
if (!isValidHKStatus($hkStatus)) {
    http_response_code(400);
    echo json_encode(array(
        'success' => false,
        'error' => 'hk_status inválido. Valores permitidos: CL, DI, IP, PU, OO, OS, INS',
        'received' => $hkStatus
    ));
    exit;
}

// Obtener configuración OPERA desde base de datos
$operaCfg = $config->getOperaConfig($user['hotel_id']);

if (!$operaCfg || empty($operaCfg['endpoint'])) {
    http_response_code(500);
    echo json_encode(array('success' => false, 'error' => 'Configuración OPERA no encontrada'));
    exit;
}

// Preparar parámetros para el builder
$params = array(
    'RoomNumber' => $roomNumber,
    'HKStatus' => strtoupper(trim($hkStatus))
);

// FOStatus opcional
$foStatus = isset($input['fo_status']) ? $input['fo_status'] : (isset($input['FOStatus']) ? $input['FOStatus'] : null);
if (!empty($foStatus)) {
    $params['FOStatus'] = $foStatus;
}

// Construir XML body
try {
    $bodyXml = buildUpdateHouseKeepingRoomStatusRequest($operaCfg, $params);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(array('success' => false, 'error' => 'Error construyendo request: ' . $e->getMessage()));
    exit;
}

// Log directory
$logDir = isset($operaCfg['log_path']) ? rtrim($operaCfg['log_path'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR : __DIR__ . '/../logs/';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}

// Log request
file_put_contents($logDir . 'update_request.json', json_encode(array(
    'timestamp' => date('Y-m-d H:i:s'),
    'user' => $user['username'],
    'input' => $input
), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

file_put_contents($logDir . 'update_body.xml', $bodyXml);

// Enviar request a OPERA
$timeout = isset($operaCfg['soap_timeout']) ? $operaCfg['soap_timeout'] : 30;
$resp = sendSoapRequestOpera('UpdateHouseKeepingRoomStatus', $bodyXml, $timeout);

// Log respuesta
$respRaw = isset($resp['raw']) ? $resp['raw'] : (isset($resp['debug']) ? $resp['debug'] : '');
file_put_contents($logDir . 'update_response.xml', $respRaw);

if (!$resp['success']) {
    $errorMsg = 'Error al actualizar en OPERA';
    if (!empty($respRaw)) {
        if (preg_match('/<faultstring>([^<]+)<\/faultstring>/i', $respRaw, $m)) {
            $errorMsg .= ': ' . $m[1];
        } elseif (preg_match('/<Text[^>]*>([^<]+)<\/Text>/i', $respRaw, $m)) {
            $errorMsg .= ': ' . $m[1];
        }
    }
    
    http_response_code(500);
    echo json_encode(array(
        'success' => false,
        'error' => $errorMsg,
        'http_code' => isset($resp['http_code']) ? $resp['http_code'] : 0
    ));
    exit;
}

// Log en sistema
$db->insert('logs_sistema', array(
    'usuario_id' => $user['id'],
    'accion' => 'update_room_status',
    'entidad' => 'habitaciones',
    'datos_nuevos' => json_encode(array('room' => $roomNumber, 'status' => strtoupper($hkStatus))),
    'ip' => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null
));

echo json_encode(array(
    'success' => true,
    'message' => 'Estado actualizado correctamente',
    'room_number' => $roomNumber,
    'new_status' => strtoupper($hkStatus),
    'status_description' => getHKStatusDescription($hkStatus)
));