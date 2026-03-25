<?php
/**
 * API para obtener información del huésped desde HTNG
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

header("Content-Type: application/json; charset=utf-8");

try {
    require_once __DIR__ . '/../includes/Config.php';
    require_once __DIR__ . '/../includes/Database.php';
    require_once __DIR__ . '/../ops/soap_client.php';
    require_once __DIR__ . '/../ops/build_reservation_lookup_request.php';
    
    $roomNumber = isset($_GET['room']) ? trim($_GET['room']) : '';
    
    if (empty($roomNumber)) {
        http_response_code(400);
        echo json_encode(array('success' => false, 'error' => 'Numero de habitacion requerido'));
        exit;
    }
    
    $guestInfo = null;
    $reservationInfo = null;
    
    $db = Database::getInstance();
    $logDir = __DIR__ . '/../logs/';
    if (!is_dir($logDir)) @mkdir($logDir, 0777, true);
    
    // DEBUG: Log room request
    @file_put_contents($logDir . 'room_details_debug.log', 
        date('Y-m-d H:i:s') . " - Solicitud para habitación: {$roomNumber}\n", FILE_APPEND);
    
    // Obtener configuración HTNG
    $canalHTNG = $db->fetchOne(
        "SELECT * FROM canales_opera WHERE tipo_protocolo = 'HTNG' AND activo = 1 LIMIT 1"
    );
    
    if (!$canalHTNG) {
        @file_put_contents($logDir . 'room_details_debug.log', 
            date('Y-m-d H:i:s') . " - ERROR: No HTNG channel found\n", FILE_APPEND);
    }
    
    if ($canalHTNG) {
        $cfgHTNG = array(
            'endpoint' => $canalHTNG['endpoint'],
            'soap_action_base' => $canalHTNG['soap_action_base'],
            'username' => $canalHTNG['username'],
            'password' => $canalHTNG['password'],
            'domain' => $canalHTNG['domain'],
            'chain_code' => $canalHTNG['chain_code'],
            'hotel_code' => $canalHTNG['hotel_code'],
            'terminal_id' => $canalHTNG['terminal_id'],
            'system_type' => $canalHTNG['system_type'],
            'destination_system' => $canalHTNG['destination_system'],
            'entity_id' => $canalHTNG['entity_id'],
            'tipo_protocolo' => 'HTNG'
        );
        
        // Construir y enviar request ReservationLookup
        $bodyXml = buildReservationLookupRequest($cfgHTNG, array(
            'room_number' => $roomNumber,
            'reservation_status' => 'CHECKED_IN'
        ));
        
        @file_put_contents($logDir . 'room_details_debug.log', 
            date('Y-m-d H:i:s') . " - Enviando request ReservationLookup para room: {$roomNumber}\n", FILE_APPEND);
        
        $result = sendSoapRequestOpera('ReservationLookup', $bodyXml, 30, $cfgHTNG);
        
        @file_put_contents($logDir . 'room_details_debug.log', 
            date('Y-m-d H:i:s') . " - Response HTTP Code: " . $result['http_code'] . "\n", FILE_APPEND);
        
        if (!$result['success']) {
            @file_put_contents($logDir . 'room_details_debug.log', 
                date('Y-m-d H:i:s') . " - ERROR: " . ($result['error'] ?? 'Unknown error') . "\n", FILE_APPEND);
        }
        
        if ($result['success'] && !empty($result['raw'])) {
            // Parsear respuesta HTNG
            $dom = new DOMDocument();
            @$dom->loadXML($result['raw']);
            $xp = new DOMXPath($dom);
            
            // Registrar namespaces HTNG
            $xp->registerNamespace('r', 'http://htng.org/PWS/2008B/SingleGuestItinerary/Reservation/Types');
            $xp->registerNamespace('c', 'http://htng.org/PWS/2008B/SingleGuestItinerary/Common/Types');
            $xp->registerNamespace('n', 'http://htng.org/PWS/2008B/SingleGuestItinerary/Name/Types');
            $xp->registerNamespace('p', 'http://htng.org/PWS/2008B/SingleGuestItinerary/PaymentPosting/Types');
            $xp->registerNamespace('a', 'http://htng.org/PWS/2008B/SingleGuestItinerary/Activity/Types');
            
            // Buscar ReservationLookup
            $resNodes = $xp->query("//ReservationLookup");
            
            if ($resNodes && $resNodes->length > 0) {
                $resNode = $resNodes->item(0);
                
                // Extraer fechas de DateRange
                $dateRangeNodes = $xp->query(".//r:DateRange", $resNode);
                $arrivalDate = null;
                $departureDate = null;
                
                if ($dateRangeNodes && $dateRangeNodes->length > 0) {
                    $startNodes = $xp->query(".//c:Start", $dateRangeNodes->item(0));
                    $endNodes = $xp->query(".//c:End", $dateRangeNodes->item(0));
                    
                    if ($startNodes && $startNodes->length > 0) {
                        $arrivalDate = substr($startNodes->item(0)->textContent, 0, 10);
                    }
                    if ($endNodes && $endNodes->length > 0) {
                        $departureDate = substr($endNodes->item(0)->textContent, 0, 10);
                    }
                }
                
                // Crear array de reserva
                $reservationInfo = array(
                    'arrivalDate' => $arrivalDate,
                    'departureDate' => $departureDate,
                    'status' => $resNode->getAttribute('reservationStatus') ?: 'OCCUPIED'
                );
                
                // Extraer nombre del huésped desde ProfileInfo
                $profileNodes = $xp->query(".//r:ProfileInfo", $resNode);
                
                if ($profileNodes && $profileNodes->length > 0) {
                    $profileNode = $profileNodes->item(0);
                    $firstNameNodes = $xp->query(".//c:FirstName", $profileNode);
                    $lastNameNodes = $xp->query(".//c:LastName", $profileNode);
                    
                    $firstName = $firstNameNodes && $firstNameNodes->length > 0 ? $firstNameNodes->item(0)->textContent : '';
                    $lastName = $lastNameNodes && $lastNameNodes->length > 0 ? $lastNameNodes->item(0)->textContent : '';
                    
                    $guestInfo = array(
                        'firstName' => $firstName,
                        'lastName' => $lastName,
                        'title' => '',
                        'fullName' => trim($firstName . ' ' . $lastName),
                        'vipCode' => ''
                    );
                }
            }
        }
    }
    
    // Obtener asignación de camarista para hoy
    $camaristInfo = null;
    $asignacionInfo = null;
    
    $hoy = date('Y-m-d');
    $asignacion = $db->fetchOne(
        "SELECT a.*, c.nombre, c.apellido
         FROM asignaciones a 
         LEFT JOIN camaristas c ON a.camarista_id = c.id 
         WHERE a.habitacion = ? AND DATE(a.fecha) = ? 
         ORDER BY a.fecha DESC 
         LIMIT 1",
        array($roomNumber, $hoy)
    );
    
    if ($asignacion && $asignacion['camarista_id']) {
        $nombreCompleto = trim(($asignacion['nombre'] ?? '') . ' ' . ($asignacion['apellido'] ?? ''));
        $camaristInfo = array(
            'id' => $asignacion['camarista_id'],
            'nombre' => $nombreCompleto ?: 'Asignado',
            'foto' => null
        );
        
        $asignacionInfo = array(
            'id' => $asignacion['id'],
            'estado' => $asignacion['estado'],
            'hora_inicio' => $asignacion['hora_inicio'],
            'hora_fin' => $asignacion['hora_fin'],
            'tipo_limpieza' => $asignacion['tipo_limpieza']
        );
    }
    
    // Devolver respuesta JSON
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array(
        'success' => true,
        'guest' => $guestInfo,
        'reservation' => $reservationInfo,
        'camarista' => $camaristInfo,
        'asignacion' => $asignacionInfo
    ), JSON_UNESCAPED_UNICODE);
    exit;
    
} catch (Exception $e) {
    error_log("room_details.php ERROR: " . $e->getMessage() . " at line " . $e->getLine());
    http_response_code(500);
    echo json_encode(array(
        'success' => false,
        'error' => $e->getMessage()
    ), JSON_UNESCAPED_UNICODE);
    exit;
}