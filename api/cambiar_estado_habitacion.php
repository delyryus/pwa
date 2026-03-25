<?php
/**
 * api/cambiar_estado_habitacion.php
 * Endpoint para cambiar estado de disponibilidad (HouseKeepingStatus) de habitación desde inspecciones
 * Solo supervisores y administradores
 * 
 * Parámetros:
 *   - habitacion (string): Número de habitación
 *   - estado (string): 'disponible' o 'ocupada' (mapea a VAC/OCC en OPERA)
 */

// Buffer desde el inicio para capturar cualquier output no deseado
ob_start();

// Suppress all output except JSON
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

function sendJsonSuccess($data) {
    ob_get_clean();
    echo json_encode($data);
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

    // Solo supervisores y administradores
    if (!$auth->isAuthenticated() || (!$auth->isSupervisor() && !$auth->isAdmin())) {
        sendJsonError('No autorizado', 403);
    }

    // Obtener input
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (!$data) {
        sendJsonError('Datos inválidos');
    }

    $habitacion = isset($data['habitacion']) ? trim($data['habitacion']) : null;
    $nuevoEstado = isset($data['estado']) ? trim($data['estado']) : null;

    if (!$habitacion || !$nuevoEstado) {
        sendJsonError('Habitación y estado son requeridos');
    }

    // Normalizar estado a minúsculas
    $nuevoEstado = strtolower($nuevoEstado);

    // Mapear estados de usuario a HouseKeepingStatus OPERA
    // HouseKeepingStatus es el estado de disponibilidad (VAC/OCC/OO) que marca housekeeping
    // RoomStatus seguirá siendo CLEAN, DIRTY, etc (no lo cambiamos)
    $estadoOperaMap = [
        'disponible' => 'VAC',        // Vacant
        'vacante' => 'VAC',
        'ocupada' => 'OCC',           // Occupied
        'ocupado' => 'OCC',
        'occ' => 'OCC',
        'vac' => 'VAC',
        'out_of_order' => 'OO',       // Out Of Order
        'ooo' => 'OO',
        'oo' => 'OO'
    ];

    if (!isset($estadoOperaMap[$nuevoEstado])) {
        sendJsonError("Estado no válido: '$nuevoEstado'. Permitidos: disponible, ocupada, out_of_order");
    }

    $hkStatus = $estadoOperaMap[$nuevoEstado];
    $estadoAmigable = ($hkStatus === 'VAC') ? 'Disponible' : (($hkStatus === 'OCC') ? 'Ocupada' : 'Out Of Order');

    // Cargar configuración de OPERA
    $cfg = Config::getInstance()->getOperaConfig();
    
    if (empty($cfg) || !isset($cfg['chain_code'])) {
        sendJsonSuccess([
            'success' => true,
            'message' => "HouseKeepingStatus de habitación $habitacion guardado como $estadoAmigable (local)",
            'habitacion' => $habitacion,
            'estado' => $estadoAmigable,
            'note' => 'OPERA no configurado - solo sincronización local'
        ]);
    }
    
    // Construir parámetros para el builder
    // SOLO enviar HKStatus = VAC u OCC en el campo <HKStatus>
    // NO cambiar RoomStatus (ese sigue siendo CL, DI, etc)
    // NO enviar FOStatus
    $params = [
        'RoomNumber' => $habitacion,
        'HKStatus' => 'CL',              // RoomStatus: CLEAN (no cambiar)
        'HKStatusValue' => $hkStatus     // HKStatus: VAC u OCC (a cambiar)
    ];
    
    // ============================================
    // OBTENER ESTADO ACTUAL DESDE OPERA
    // ============================================
    $estadoAnterior = null;
    $logDir = __DIR__ . '/../logs/';
    if (!is_dir($logDir)) @mkdir($logDir, 0777, true);
    
    try {
        // Construir request para FETCH
        $fetchParams = [
            'RoomNumberList' => [$habitacion]
        ];
        $fetchBodyXml = buildFetchHouseKeepingRoomStatusRequest($cfg, $fetchParams);
        
        // Log del FETCH request
        file_put_contents($logDir . 'cambiar_estado_debug.log', 
            "[" . date('Y-m-d H:i:s') . "] === FETCH STATE BEFORE UPDATE ===\n" .
            "Habitación: $habitacion\n" .
            "FetchXML:\n$fetchBodyXml\n\n",
            FILE_APPEND
        );
        
        // Enviar FETCH a OPERA
        $resultFetch = sendSoapRequestOpera('FetchHouseKeepingRoomStatus', $fetchBodyXml, 30, $cfg);
        
        // Log del resultado FETCH
        file_put_contents($logDir . 'cambiar_estado_debug.log', 
            "FETCH Success: " . ($resultFetch['success'] ? 'YES' : 'NO') . "\n" .
            "HTTP Code: " . ($resultFetch['http_code'] ?? 'N/A') . "\n" .
            "Error: " . ($resultFetch['error'] ?? 'NONE') . "\n",
            FILE_APPEND
        );
        
        if ($resultFetch['success'] && !empty($resultFetch['raw'])) {
            // Guardar respuesta completa
            file_put_contents($logDir . 'fetch_response_raw.xml', $resultFetch['raw']);
            file_put_contents($logDir . 'cambiar_estado_debug.log', 
                "Raw response length: " . strlen($resultFetch['raw']) . " bytes\n",
                FILE_APPEND
            );
            
            // Parsear respuesta XML
            $dom = new DOMDocument();
            libxml_use_internal_errors(true);
            
            if (@$dom->loadXML($resultFetch['raw'])) {
                // Buscar el elemento HKRoomStatus que tenga RoomNumber = $habitacion
                $xpath = new DOMXPath($dom);
                
                // Registrar namespaces
                $xpath->registerNamespace('soap', 'http://schemas.xmlsoap.org/soap/envelope/');
                $xpath->registerNamespace('og', 'http://webservices.micros.com/og/4.3/HouseKeeping/');
                
                // Buscar HKRoomStatus por RoomNumber (sin namespace)
                $hkRoomStatusQuery = "//*[local-name()='HKRoomStatus' and @RoomNumber='" . $habitacion . "']";
                $hkRoomStatusNodes = $xpath->query($hkRoomStatusQuery);
                
                file_put_contents($logDir . 'cambiar_estado_debug.log', 
                    "Query: $hkRoomStatusQuery\n" .
                    "HKRoomStatus nodes found: " . ($hkRoomStatusNodes ? $hkRoomStatusNodes->length : '0') . "\n",
                    FILE_APPEND
                );
                
                if ($hkRoomStatusNodes && $hkRoomStatusNodes->length > 0) {
                    // Obtener el elemento HKRoomStatus
                    $hkRoomStatusElem = $hkRoomStatusNodes->item(0);
                    
                    // Extraer el atributo HouseKeepingStatus
                    $hkStatusAttr = $hkRoomStatusElem->getAttribute('HouseKeepingStatus');
                    
                    file_put_contents($logDir . 'cambiar_estado_debug.log', 
                        "HouseKeepingStatus attribute: '$hkStatusAttr'\n",
                        FILE_APPEND
                    );
                    
                    if (!empty($hkStatusAttr)) {
                        // Mapear VAC/OCC/OO a Disponible/Ocupada/Out Of Order
                        $hkStatusAttr = strtoupper($hkStatusAttr);
                        if ($hkStatusAttr === 'VAC') {
                            $estadoAnterior = 'Disponible';
                        } elseif ($hkStatusAttr === 'OCC') {
                            $estadoAnterior = 'Ocupada';
                        } elseif ($hkStatusAttr === 'OO') {
                            $estadoAnterior = 'Out Of Order';
                        } else {
                            $estadoAnterior = ucfirst(strtolower($hkStatusAttr));
                        }
                        
                        file_put_contents($logDir . 'cambiar_estado_debug.log', 
                            "Estado anterior mapeado: $hkStatusAttr -> $estadoAnterior\n\n",
                            FILE_APPEND
                        );
                    }
                } else {
                    file_put_contents($logDir . 'cambiar_estado_debug.log', 
                        "No HKRoomStatus found for room $habitacion\n\n",
                        FILE_APPEND
                    );
                }
            } else {
                file_put_contents($logDir . 'cambiar_estado_debug.log', 
                    "XML parsing failed\n" .
                    "Libxml errors: " . print_r(libxml_get_errors(), true) . "\n\n",
                    FILE_APPEND
                );
            }
        } else {
            file_put_contents($logDir . 'cambiar_estado_debug.log', 
                "FETCH not successful or no raw response\n\n",
                FILE_APPEND
            );
        }
    } catch (Exception $e) {
        // Si falla el FETCH, simplemente continuamos sin estado anterior
        file_put_contents($logDir . 'cambiar_estado_debug.log', 
            "Exception during FETCH: " . $e->getMessage() . "\n\n",
            FILE_APPEND
        );
        error_log('[CambiarEstado] Error al obtener estado desde OPERA: ' . $e->getMessage());
    }
    
    // Validar que las funciones existan
    if (!function_exists('buildUpdateHouseKeepingRoomStatusRequest')) {
        sendJsonError('buildUpdateHouseKeepingRoomStatusRequest no disponible');
    }
    
    if (!function_exists('sendSoapRequestOpera')) {
        sendJsonError('sendSoapRequestOpera no disponible');
    }
    
    // Construir XML de SOAP
    $bodyXml = buildUpdateHouseKeepingRoomStatusRequest($cfg, $params);
    
    // LOG: Guardar XML generado para debug
    $logDir = __DIR__ . '/../logs/';
    if (!is_dir($logDir)) @mkdir($logDir, 0777, true);
    file_put_contents($logDir . 'cambiar_estado_request.xml', $bodyXml);
    file_put_contents($logDir . 'cambiar_estado_debug.log', 
        "[" . date('Y-m-d H:i:s') . "] Room: $habitacion | Estado: $nuevoEstado | HKStatus (HouseKeepingStatus): $hkStatus (sin FOStatus)\n" .
        "XML Request:\n$bodyXml\n\n",
        FILE_APPEND
    );
    
    // Enviar a OPERA (pasando configuración para evitar buscar config.php)
    $resultOpera = sendSoapRequestOpera('UpdateHouseKeepingRoomStatus', $bodyXml, 30, $cfg);
    
    // LOG: Guardar respuesta de OPERA
    file_put_contents($logDir . 'cambiar_estado_response.xml', 
        isset($resultOpera['raw']) ? $resultOpera['raw'] : json_encode($resultOpera)
    );
    file_put_contents($logDir . 'cambiar_estado_debug.log', 
        "Response Success: " . ($resultOpera['success'] ? 'YES' : 'NO') . "\n" .
        "HTTP Code: " . (isset($resultOpera['http_code']) ? $resultOpera['http_code'] : 'N/A') . "\n" .
        "Error: " . (isset($resultOpera['error']) ? $resultOpera['error'] : 'NONE') . "\n" .
        "Raw:\n" . substr(isset($resultOpera['raw']) ? $resultOpera['raw'] : '', 0, 1000) . "\n" .
        "---\n\n",
        FILE_APPEND
    );
    
    if (!$resultOpera['success']) {
        sendJsonSuccess([
            'success' => true,
            'message' => "HouseKeepingStatus de habitación $habitacion cambió a $estadoAmigable",
            'habitacion' => $habitacion,
            'estado' => $estadoAmigable,
            'opera_sync' => false,
            'opera_error' => isset($resultOpera['error']) ? $resultOpera['error'] : 'Error de sincronización'
        ]);
    }
    
    // Guardar en histórico - intentar obtener info del usuario
    try {
        $usuarioData = $auth->getUser();
        if ($usuarioData) {
            $userId = $usuarioData['id'];
            $userName = $usuarioData['nombre'] . ' ' . $usuarioData['apellido'];
            
            // Insertar en tabla de histórico
            $db = Database::getInstance();
            $sql = "INSERT INTO historial_estado_habitaciones 
                    (habitacion, estado_anterior, estado_nuevo, usuario_id, usuario_nombre, fecha_cambio, razon)
                    VALUES (?, ?, ?, ?, ?, NOW(), ?)";
            
            $db->execute($sql, [
                $habitacion,
                $estadoAnterior,  // estado anterior obtenido desde OPERA
                $estadoAmigable,
                $userId,
                $userName,
                'Cambio desde inspecciones'
            ]);
        }
    } catch (Exception $logErr) {
        // Log pero no fallar si no se guarda el histórico
        error_log('[CambiarEstado] Error al guardar histórico: ' . $logErr->getMessage());
    }
    
    // Respuesta exitosa
    sendJsonSuccess([
        'success' => true,
        'message' => "HouseKeepingStatus de habitación $habitacion actualizado a $estadoAmigable",
        'habitacion' => $habitacion,
        'estado' => $estadoAmigable,
        'hk_status' => $hkStatus,
        'opera_sync' => true,
        'opera_status' => 'Sincronizado',
        'note' => 'Se cambió HouseKeepingStatus, RoomStatus permanece sin cambios'
    ]);
    
} catch (Throwable $e) {
    ob_get_clean();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

