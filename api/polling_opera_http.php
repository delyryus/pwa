<?php
/**
 * api/polling_opera_http.php
 * Endpoint HTTP para polling de Opera
 * Puede ser llamado cada 30 segundos mediante:
 * - Cron jobs (Linux/Mac)
 * - Scheduled Tasks (Windows)
 * - Llamadas AJAX desde frontend
 * - Herramientas como curl
 * 
 * Uso:
 * curl http://localhost/housekeepingv2/api/polling_opera_http.php
 */

header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', 0);

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/auto_asignar.php';

$config = Config::getInstance();
$db = Database::getInstance();
$operaConfig = $config->getOperaConfig();

$response = [
    'success' => false,
    'timestamp' => date('Y-m-d H:i:s'),
    'data' => []
];

if (!$operaConfig) {
    http_response_code(500);
    $response['error'] = 'Configuración OPERA no encontrada';
    echo json_encode($response);
    exit;
}

try {
    // ========== 1. OBTENER HABITACIONES SUCIAS ==========
    $habitaciones = [];
    try {
        $chain = htmlspecialchars($operaConfig['chain_code'], ENT_XML1);
        $hotel = htmlspecialchars($operaConfig['hotel_code'], ENT_XML1);
        
        $bodyXml = '<FetchHouseKeepingRoomStatusRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">'
                 . "<HotelReference chainCode=\"{$chain}\" hotelCode=\"{$hotel}\" />"
                 . '<Criteria/>'
                 . '</FetchHouseKeepingRoomStatusRequest>';
        
        $resp = sendOperaRequest($operaConfig, $bodyXml);
        if ($resp['success']) {
            $rooms = parseOperaResponse($resp['raw']);
            $habitaciones = array_filter($rooms, function($room) {
                return strtoupper($room['roomStatus'] ?? '') === 'DIRTY' || strtoupper($room['roomStatus'] ?? '') === 'DI';
            });
            $habitaciones = array_values($habitaciones);
        }
    } catch (Exception $e) {
        error_log("Error obteniendo habitaciones: " . $e->getMessage());
    }
    
    // ========== 2. VERIFICAR SI HAY NUEVAS HABITACIONES ==========
    $habitacionesNuevas = 0;
    if (!empty($habitaciones)) {
        // Obtener últimas habitaciones consultadas
        $ultimaConsulta = $db->fetchOne(
            "SELECT habitaciones_json FROM polling_log 
             ORDER BY fecha_consulta DESC LIMIT 1"
        );
        
        $habitacionesAnteriores = $ultimaConsulta 
            ? json_decode($ultimaConsulta['habitaciones_json'], true) 
            : [];
        
        $habitacionesAntIds = array_map(function($h) { return $h['roomNumber']; }, $habitacionesAnteriores);
        
        $nuevas = array_filter($habitaciones, function($h) use ($habitacionesAntIds) {
            return !in_array($h['roomNumber'], $habitacionesAntIds);
        });
        
        $habitacionesNuevas = count($nuevas);
        
        if ($habitacionesNuevas > 0) {
            // Notificar
            notificarSupervisores($db, "Nuevas habitaciones sucias: $habitacionesNuevas");
        }
    }
    
    // ========== 3. OBTENER TICKETS DE MANTENIMIENTO ==========
    $tickets = [];
    try {
        $chain = htmlspecialchars($operaConfig['chain_code'], ENT_XML1);
        $hotel = htmlspecialchars($operaConfig['hotel_code'], ENT_XML1);
        
        $bodyXml = '<FetchMaintenanceRequesRequest xmlns="http://webservices.micros.com/ows/5.1/Maintenance.wsdl">'
                 . "<HotelReference chainCode=\"{$chain}\" hotelCode=\"{$hotel}\" />"
                 . '<RequestStatuses>'
                 . '  <RequestStatus>NEW</RequestStatus>'
                 . '</RequestStatuses>'
                 . '</FetchMaintenanceRequesRequest>';
        
        $resp = sendOperaRequest($operaConfig, $bodyXml);
        if ($resp['success']) {
            $tickets = parseMaintenanceResponse($resp['raw']);
        }
    } catch (Exception $e) {
        error_log("Error obteniendo tickets: " . $e->getMessage());
    }
    
    // ========== 4. VERIFICAR NUEVOS TICKETS ==========
    $ticketsNuevos = 0;
    if (!empty($tickets)) {
        $ultimaConsultaTickets = $db->fetchOne(
            "SELECT tickets_json FROM polling_log 
             ORDER BY fecha_consulta DESC LIMIT 1"
        );
        
        $ticketsAnteriores = $ultimaConsultaTickets 
            ? json_decode($ultimaConsultaTickets['tickets_json'], true) 
            : [];
        
        $ticketsAntIds = array_map(function($t) { return $t['id']; }, $ticketsAnteriores);
        
        $nuevos = array_filter($tickets, function($t) use ($ticketsAntIds) {
            return !in_array($t['id'], $ticketsAntIds);
        });
        
        $ticketsNuevos = count($nuevos);
        
        if ($ticketsNuevos > 0) {
            // Guardar nuevos tickets
            foreach ($nuevos as $ticket) {
                $db->execute(
                    "INSERT IGNORE INTO mis_tickets 
                    (numero_ticket, habitacion, tipo, descripcion, estado, piso, opera_id, fecha_creacion)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                    [
                        $ticket['id'] ?? '',
                        $ticket['roomNumber'] ?? '',
                        $ticket['type'] ?? 'GENERAL',
                        $ticket['description'] ?? '',
                        $ticket['status'] ?? 'ABIERTO',
                        $ticket['floor'] ?? '',
                        $ticket['id'] ?? ''
                    ]
                );
            }
            
            // Notificar
            notificarSupervisores($db, "Nuevos tickets de mantenimiento: $ticketsNuevos");
        }
    }
    
    // ========== 5. REGISTRAR EN LOG ==========
    $db->execute(
        "INSERT INTO polling_log (habitaciones_count, habitaciones_nuevas, tickets_count, tickets_nuevos, habitaciones_json, tickets_json)
         VALUES (?, ?, ?, ?, ?, ?)",
        [
            count($habitaciones),
            $habitacionesNuevas,
            count($tickets),
            $ticketsNuevos,
            json_encode($habitaciones),
            json_encode($tickets)
        ]
    );
    
    // ========== 6. RESPUESTA ==========
    $response['success'] = true;
    $response['data'] = [
        'habitaciones_total' => count($habitaciones),
        'habitaciones_nuevas' => $habitacionesNuevas,
        'tickets_total' => count($tickets),
        'tickets_nuevos' => $ticketsNuevos
    ];
    
    http_response_code(200);
    
} catch (Exception $e) {
    http_response_code(500);
    $response['error'] = $e->getMessage();
    error_log("Error en polling HTTP: " . $e->getMessage());
}

echo json_encode($response);

// ============================================
// FUNCIONES AUXILIARES
// ============================================

/**
 * Parsear respuesta de tickets de mantenimiento
 */
function parseMaintenanceResponse($xmlString) {
    $tickets = [];
    
    try {
        $dom = new DOMDocument();
        @$dom->loadXML($xmlString);
        
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('m', 'http://webservices.micros.com/ows/5.1/Maintenance.wsdl');
        
        $maintenanceReqs = $xpath->query('//m:MaintenanceRequest');
        
        foreach ($maintenanceReqs as $req) {
            $getAttr = function($path, $default = '') use ($xpath, $req) {
                $nodes = $xpath->query($path, $req);
                return ($nodes->length > 0) ? $nodes->item(0)->nodeValue : $default;
            };
            
            $tickets[] = [
                'id' => $getAttr('@ID'),
                'roomNumber' => $getAttr('@RoomNumber'),
                'type' => $getAttr('@Type'),
                'description' => $getAttr('m:Description'),
                'floor' => $getAttr('@Floor'),
                'status' => $getAttr('@Status'),
                'createdDate' => $getAttr('@CreatedDate'),
            ];
        }
    } catch (Exception $e) {
        error_log("Error parseando mantenimiento: " . $e->getMessage());
    }
    
    return $tickets;
}

/**
 * Notificar supervisores vía push notification
 */
function notificarSupervisores(&$db, $mensaje) {
    try {
        $supervisores = $db->fetchAll(
            "SELECT u.id, u.nombre, s.push_endpoint FROM usuarios u
             LEFT JOIN supervisor_push s ON u.id = s.usuario_id
             WHERE u.rol IN ('supervisor', 'admin') AND u.activo = 1"
        );
        
        foreach ($supervisores as $sup) {
            // Aquí podrías enviar push notifications
            // Por ahora solo registramos
            error_log("Notificación para {$sup['nombre']}: $mensaje");
        }
    } catch (Exception $e) {
        error_log("Error notificando: " . $e->getMessage());
    }
}
