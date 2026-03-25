<?php
/**
 * api/cambiar_room_status.php
 * Cambiar RoomStatus (para mantenimiento - OO, CL, DI, etc)
 * Distinto a cambiar_estado_habitacion.php que cambia HouseKeepingStatus
 */

// Buffer desde el inicio para capturar cualquier output no deseado
ob_start();

// Desactivar output de errores - solo JSON
error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', 0);
ini_set('log_errors', 0);

header('Content-Type: application/json; charset=utf-8');

function sendJsonError($message, $code = 400) {
    ob_get_clean();
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $message]);
    exit;
}

try {
    require_once __DIR__ . '/../includes/Auth.php';
    require_once __DIR__ . '/../includes/Config.php';
    require_once __DIR__ . '/../includes/Database.php';
    require_once __DIR__ . '/../ops/soap_client.php';
    require_once __DIR__ . '/../ops/build_update_housekeeping_room_status_xml.php';
    require_once __DIR__ . '/../ops/build_fetch_housekeeping_room_status_xml.php';

    $auth = Auth::getInstance();
    if (!$auth->isAuthenticated()) {
        sendJsonError('No autenticado', 401);
    }

    // Verificar permisos (supervisor o admin)
    if (!$auth->isSupervisor() && !$auth->isAdmin() && !$auth->isMantenimiento()) {
        sendJsonError('Acceso denegado', 403);
    }

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    $habitacion = isset($data['habitacion']) ? trim($data['habitacion']) : '';
    $nuevoStatus = isset($data['status']) ? strtoupper(trim($data['status'])) : '';

    if (!$habitacion || !$nuevoStatus) {
        sendJsonError('Habitación y status requeridos');
    }

    // Mapear estados válidos para RoomStatus
    // Mapear a valores COMPLETOS que OPERA espera (SIN underscore)
    $statusValidos = [
        'OO' => 'OUTOFSERVICE',      // Out Of Order → OUTOFSERVICE
        'OUT_OF_ORDER' => 'OUTOFSERVICE',
        'CL' => 'CLEAN',             // Clean
        'CLEAN' => 'CLEAN',
        'DI' => 'DIRTY',             // Dirty
        'DIRTY' => 'DIRTY',
        'IP' => 'INSPECTED',         // Inspected
        'INS' => 'INSPECTED',
        'INSPECTED' => 'INSPECTED',
        'PU' => 'PICKUP',            // Pickup
        'PICKUP' => 'PICKUP',
        'OS' => 'OUTOFSERVICE',      // Out Of Service
        'OOS' => 'OUTOFSERVICE',
        'OUT_OF_SERVICE' => 'OUTOFSERVICE',
        'OUTOFORDER' => 'OUTOFSERVICE'
    ];

    if (!isset($statusValidos[$nuevoStatus])) {
        sendJsonError("Status '$nuevoStatus' no válido");
    }

    $statusOpera = $statusValidos[$nuevoStatus];
    $db = Database::getInstance();
    $cfg = Config::getInstance()->getOperaConfig();

    // Validar que las funciones existan
    if (!function_exists('buildUpdateHouseKeepingRoomStatusRequest')) {
        sendJsonError('buildUpdateHouseKeepingRoomStatusRequest no disponible', 500);
    }

    if (!function_exists('sendSoapRequestOpera')) {
        sendJsonError('sendSoapRequestOpera no disponible', 500);
    }

    // ============================================
    // OBTENER ESTADO ACTUAL DESDE OPERA
    // ============================================
    $estadoAnterior = null;
    $houseKeepingStatusActual = 'VAC';  // Default
    $logDir = __DIR__ . '/../logs/';
    if (!is_dir($logDir)) @mkdir($logDir, 0777, true);

    try {
        // Construir request para FETCH
        $fetchParams = [
            'RoomNumberList' => [$habitacion]
        ];
        $fetchBodyXml = buildFetchHouseKeepingRoomStatusRequest($cfg, $fetchParams);

        // Log del FETCH request
        file_put_contents($logDir . 'cambiar_room_status_debug.log', 
            "[" . date('Y-m-d H:i:s') . "] === FETCH STATE BEFORE UPDATE ===\n" .
            "Habitación: $habitacion\n" .
            "Target RoomStatus: $statusOpera\n" .
            "FetchXML:\n$fetchBodyXml\n\n",
            FILE_APPEND
        );

        // Enviar FETCH a OPERA
        $resultFetch = sendSoapRequestOpera('FetchHouseKeepingRoomStatus', $fetchBodyXml, 30, $cfg);

        if ($resultFetch['success'] && !empty($resultFetch['raw'])) {
            file_put_contents($logDir . 'fetch_room_status_raw.xml', $resultFetch['raw']);
            
            // Parsear XML para obtener estado actual
            $dom = new DOMDocument();
            if (@$dom->loadXML($resultFetch['raw'])) {
                $xpath = new DOMXPath($dom);
                $xpath->registerNamespace('hk', 'http://webservices.micros.com/og/4.3/HouseKeeping/');
                
                $hkRoomStatusElems = $xpath->query("//hk:HKRoomStatus[@RoomNumber='$habitacion']");
                
                if ($hkRoomStatusElems->length > 0) {
                    $hkRoomStatusElem = $hkRoomStatusElems->item(0);
                    
                    // Obtener RoomStatus actual Y HouseKeepingStatus actual
                    $roomStatusAttr = $hkRoomStatusElem->getAttribute('RoomStatus');
                    $houseKeepingStatusActual = $hkRoomStatusElem->getAttribute('HouseKeepingStatus');
                    
                    $estadoAnterior = $roomStatusAttr;
                    
                    file_put_contents($logDir . 'cambiar_room_status_debug.log', 
                        "RoomStatus actual: '$estadoAnterior'\n" .
                        "HouseKeepingStatus actual: '$houseKeepingStatusActual'\n\n",
                        FILE_APPEND
                    );
                }
            }
        }
    } catch (Exception $e) {
        file_put_contents($logDir . 'cambiar_room_status_debug.log', 
            "Error en FETCH: " . $e->getMessage() . "\n\n",
            FILE_APPEND
        );
    }

    // ============================================
    // CONSTRUIR XML PARA ACTUALIZAR ROOM STATUS
    // ============================================
    // Según documentación oficial de OPERA:
    // RoomStatus, FOStatus, HKStatus deben ser ELEMENTOS (no atributos)
    // RoomStatus valores: CLEAN, DIRTY, OUTOFORDER, PICKUP, INSPECTED, OUTOFSERVICE
    // FOStatus y HKStatus: VACANT o OCCUPIED
    
    // Convertir HouseKeepingStatus a VACANT/OCCUPIED
    $foStatus = $houseKeepingStatusActual;
    if ($foStatus === 'VAC') $foStatus = 'VACANT';
    if ($foStatus === 'OCC') $foStatus = 'OCCUPIED';
    
    $updateXml = '<UpdateHouseKeepingRoomStatusRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">';
    $updateXml .= '<HotelReference chainCode="' . htmlspecialchars($cfg['chain_code'], ENT_XML1) . '" hotelCode="' . htmlspecialchars($cfg['hotel_code'], ENT_XML1) . '" />';
    $updateXml .= '<Criteria>';
    $updateXml .= '<HouseKeepingStatus xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">';
    $updateXml .= '<HouseKeepingStatus>';
    $updateXml .= '<RoomNo>' . htmlspecialchars($habitacion, ENT_XML1) . '</RoomNo>';
    // RoomStatus como ELEMENTO (OUTOFORDER sin underscore)
    $updateXml .= '<RoomStatus>' . htmlspecialchars($statusOpera, ENT_XML1) . '</RoomStatus>';
    // HKStatus como ELEMENTO (mantener disponibilidad)
    // NO incluir FOStatus - no se puede modificar según OPERA
    $updateXml .= '<HKStatus>' . htmlspecialchars($foStatus, ENT_XML1) . '</HKStatus>';
    $updateXml .= '</HouseKeepingStatus>';
    $updateXml .= '</HouseKeepingStatus>';
    $updateXml .= '</Criteria>';
    $updateXml .= '</UpdateHouseKeepingRoomStatusRequest>';

    file_put_contents($logDir . 'cambiar_room_status_debug.log', 
        "=== UPDATE REQUEST ===\n" .
        "UpdateXML:\n$updateXml\n\n",
        FILE_APPEND
    );

    // ============================================
    // ENVIAR UPDATE A OPERA
    // ============================================
    $result = sendSoapRequestOpera('UpdateHouseKeepingRoomStatus', $updateXml, 30, $cfg);

    file_put_contents($logDir . 'cambiar_room_status_debug.log', 
        "Update Success: " . ($result['success'] ? 'YES' : 'NO') . "\n" .
        "HTTP Code: " . ($result['http_code'] ?? 'N/A') . "\n" .
        "Error: " . ($result['error'] ?? 'NONE') . "\n",
        FILE_APPEND
    );

    if ($result['success']) {
        // Guardar en histórico usando la misma tabla que inspecciones
        try {
            $usuarioData = $auth->getUser();
            if ($usuarioData) {
                $userId = $usuarioData['id'];
                $userName = $usuarioData['nombre'] . ' ' . $usuarioData['apellido'];
                
                $db->execute(
                    "INSERT INTO historial_estado_habitaciones 
                     (habitacion, estado_anterior, estado_nuevo, usuario_id, usuario_nombre, fecha_cambio, razon)
                     VALUES (?, ?, ?, ?, ?, NOW(), ?)",
                    [
                        $habitacion,
                        $estadoAnterior ?? 'UNKNOWN',
                        $statusOpera,
                        $userId,
                        $userName,
                        'Cambio desde mantenimiento (RoomStatus)'
                    ]
                );
            }
        } catch (Exception $logErr) {
            // Log pero no fallar si no se guarda el histórico
            error_log('[CambiarRoomStatus] Error al guardar histórico: ' . $logErr->getMessage());
        }

        ob_get_clean();
        echo json_encode([
            'success' => true,
            'message' => "RoomStatus de habitación $habitacion actualizado a $statusOpera",
            'room' => $habitacion,
            'old_status' => $estadoAnterior,
            'new_status' => $statusOpera,
            'opera_sync' => true
        ]);
        exit;
    } else {
        sendJsonError($result['error'] ?? 'Error al actualizar estado en OPERA', 500);
    }

} catch (Exception $e) {
    ob_get_clean();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
    exit;
}
?>
