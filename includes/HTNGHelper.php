<?php
/**
 * Helper para obtener reservaciones desde HTNG
 * Esta función NO hace echo ni exit, solo devuelve los datos
 * Usado por fetch_reservations_htng.php y fetch_reservation_by_room.php
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/../ops/soap_client.php';
require_once __DIR__ . '/../ops/build_reservation_lookup_request.php';

function getHTNGReservations() {
    $logFile = __DIR__ . '/../logs/fetch_reservations_debug.log';
    @mkdir(dirname($logFile), 0777, true);
    
    $db = Database::getInstance();
    
    // Cache file
    $cacheFile = __DIR__ . '/../cache/htng_reservations.json';
    $cacheValiditySeconds = 300; // 5 minutos
    
    // Verificar si el cache es válido
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheValiditySeconds) {
        file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: Usando cache válido\n", FILE_APPEND);
        $cachedData = json_decode(file_get_contents($cacheFile), true);
        if ($cachedData && isset($cachedData['reservations'])) {
            return array('success' => true, 'reservations' => $cachedData['reservations'], 'source' => 'cache');
        }
    }
    
    file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: Cache no válido o no existe, llamando a HTNG\n", FILE_APPEND);
    
    try {
        // Obtener configuración HTNG
        $canalData = $db->fetchOne(
            "SELECT * FROM canales_opera WHERE tipo_protocolo = 'HTNG' AND activo = 1 LIMIT 1"
        );
        
        if (!$canalData) {
            file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: No hay canal HTNG configurado\n", FILE_APPEND);
            return array('success' => false, 'error' => 'No hay canal HTNG configurado', 'reservations' => array());
        }
        
        // Construir configuración
        $cfg = array(
            'endpoint' => $canalData['endpoint'],
            'soap_action_base' => $canalData['soap_action_base'],
            'username' => $canalData['username'],
            'password' => $canalData['password'],
            'domain' => $canalData['domain'],
            'chain_code' => $canalData['chain_code'],
            'hotel_code' => $canalData['hotel_code'],
            'terminal_id' => $canalData['terminal_id'],
            'system_type' => $canalData['system_type'],
            'destination_system' => $canalData['destination_system'],
            'entity_id' => $canalData['entity_id'],
            'tipo_protocolo' => 'HTNG',
            'htng_namespace' => $canalData['htng_namespace'] ?? '',
            'htng_soap_action' => $canalData['htng_soap_action'] ?? ''
        );
        
        file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: Ejecutando SOAP request\n", FILE_APPEND);
        
        // Generar body y ejecutar SOAP
        $bodyXml = buildReservationLookupRequest($cfg, array());
        $result = sendSoapRequestOpera('ReservationLookup', $bodyXml, 120, $cfg);
        
        if (!$result['success']) {
            file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: SOAP error: " . ($result['error'] ?? 'Unknown') . "\n", FILE_APPEND);
            return array('success' => false, 'error' => 'Error en SOAP request', 'reservations' => array());
        }
        
        // Parsear XML
        $response = $result['raw'];
        file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: Parsing XML (" . strlen($response) . " bytes)\n", FILE_APPEND);
        
        $xml = new SimpleXMLElement($response);
        
        // Registrar namespaces
        $namespaces = $xml->getDocNamespaces(true);
        foreach ($namespaces as $prefix => $uri) {
            if ($prefix === '') {
                $xml->registerXPathNamespace('default', $uri);
            } else {
                $xml->registerXPathNamespace($prefix, $uri);
            }
        }
        
        // Extraer reservaciones
        $reservationNodes = $xml->xpath('//ReservationLookup');
        $reservations = array();
        
        file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: Found " . count($reservationNodes) . " ReservationLookup elements\n", FILE_APPEND);
        
        foreach ($reservationNodes as $node) {
            $reservation = array();
            
            // ReservationID
            $resID = $node->xpath('.//*[local-name()="ReservationID"]');
            if (!empty($resID)) $reservation['id'] = (string)$resID[0];
            
            // Status
            $reservation['status'] = (string)$node['reservationStatus'] ?? '';
            
            // RoomNumber
            $roomNum = $node->xpath('.//*[local-name()="RoomNumber"]');
            if (!empty($roomNum)) $reservation['roomNumber'] = (string)$roomNum[0];
            
            // Guest name
            $firstName = $node->xpath('.//*[local-name()="FirstName"]');
            $lastName = $node->xpath('.//*[local-name()="LastName"]');
            $fname = !empty($firstName) ? (string)$firstName[0] : '';
            $lname = !empty($lastName) ? (string)$lastName[0] : '';
            if (!empty($fname) || !empty($lname)) {
                $reservation['guestName'] = trim($fname . ' ' . $lname);
            }
            
            // Dates
            $arrivalDate = $node->xpath('.//*[local-name()="DateRange"]/*[local-name()="Start"]');
            if (!empty($arrivalDate)) $reservation['arrivalDate'] = (string)$arrivalDate[0];
            
            $departureDate = $node->xpath('.//*[local-name()="DateRange"]/*[local-name()="End"]');
            if (!empty($departureDate)) $reservation['departureDate'] = (string)$departureDate[0];
            
            // Occupants
            $adults = $node->xpath('.//*[local-name()="Adults"] | .//*[local-name()="NumAdults"]');
            if (!empty($adults)) $reservation['adults'] = (int)$adults[0];
            
            $children = $node->xpath('.//*[local-name()="Children"] | .//*[local-name()="NumChildren"]');
            if (!empty($children)) $reservation['children'] = (int)$children[0];
            
            if (!empty($reservation)) {
                $reservations[] = $reservation;
            }
        }
        
        file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: Parsed " . count($reservations) . " reservations\n", FILE_APPEND);
        
        // Guardar en cache
        @mkdir(dirname($cacheFile), 0777, true);
        file_put_contents($cacheFile, json_encode(array('success' => true, 'reservations' => $reservations)));
        file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: Guardado en cache\n", FILE_APPEND);
        
        return array('success' => true, 'reservations' => $reservations, 'source' => 'htng');
        
    } catch (Exception $e) {
        file_put_contents($logFile, date('Y-m-d H:i:s') . " - getHTNGReservations: Exception: " . $e->getMessage() . "\n", FILE_APPEND);
        return array('success' => false, 'error' => $e->getMessage(), 'reservations' => array());
    }
}
?>
