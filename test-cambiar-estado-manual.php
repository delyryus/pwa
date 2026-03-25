<?php
/**
 * Test manual: Simular cambio de estado de habitación
 * Accede desde: http://localhost/test-cambiar-estado-manual.php?habitacion=101&estado=disponible
 */

// Buffer para capturar output
ob_start();

header('Content-Type: application/json; charset=utf-8');

if (!isset($_GET['habitacion']) || !isset($_GET['estado'])) {
    ob_get_clean();
    echo json_encode(['error' => 'Parámetros requeridos: habitacion, estado']);
    exit;
}

$habitacion = trim($_GET['habitacion']);
$estado = trim($_GET['estado']);

// Incluir dependencias
require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/ops/soap_client.php';
require_once __DIR__ . '/ops/build_update_housekeeping_room_status_xml.php';

try {
    // Mapear estado
    $estadoMap = [
        'disponible' => 'VAC',
        'vacante' => 'VAC',
        'ocupada' => 'OCC',
        'ocupado' => 'OCC'
    ];
    
    $estado_lower = strtolower($estado);
    if (!isset($estadoMap[$estado_lower])) {
        ob_get_clean();
        echo json_encode(['error' => "Estado inválido: $estado"]);
        exit;
    }
    
    $cfg = Config::getInstance()->getOperaConfig();
    
    if (empty($cfg) || !isset($cfg['chain_code'])) {
        ob_get_clean();
        echo json_encode([
            'success' => false,
            'message' => 'OPERA no configurado',
            'habitacion' => $habitacion,
            'estado' => $estado,
            'xml' => 'N/A'
        ]);
        exit;
    }
    
    // Construir XML
    $params = [
        'RoomNumber' => $habitacion,
        'HKStatus' => 'CL',
        'FOStatus' => $estadoMap[$estado_lower]
    ];
    
    $xml = buildUpdateHouseKeepingRoomStatusRequest($cfg, $params);
    
    // Enviar a OPERA
    $result = sendSoapRequestOpera('UpdateHouseKeepingRoomStatus', $xml);
    
    // Guardar logs
    $logDir = __DIR__ . '/logs/';
    if (!is_dir($logDir)) @mkdir($logDir, 0777, true);
    
    file_put_contents($logDir . 'manual_test_request.xml', $xml);
    file_put_contents($logDir . 'manual_test_response.xml', isset($result['raw']) ? $result['raw'] : json_encode($result));
    
    ob_get_clean();
    echo json_encode([
        'success' => $result['success'],
        'habitacion' => $habitacion,
        'estado' => $estado,
        'hk_status' => $estadoMap[$estado_lower],
        'xml' => $xml,
        'opera_response_code' => isset($result['http_code']) ? $result['http_code'] : 'N/A',
        'opera_success' => $result['success'],
        'opera_error' => isset($result['error']) ? $result['error'] : 'None',
        'logs' => [
            'request' => $logDir . 'manual_test_request.xml',
            'response' => $logDir . 'manual_test_response.xml'
        ]
    ]);
    
} catch (Exception $e) {
    ob_get_clean();
    echo json_encode([
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
}
?>
