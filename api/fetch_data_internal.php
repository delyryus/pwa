<?php
/**
 * fetch_data_internal.php - VersiÃ³n interna sin headers
 * Retorna solo el JSON sin headers ni exit
 */

try {
    require_once __DIR__ . '/../includes/Config.php';
    require_once __DIR__ . '/../includes/Database.php';

    $logDir = __DIR__ . '/../logs/';
    if (!is_dir($logDir)) @mkdir($logDir, 0777, true);

    // Obtener max_rooms del caché de license_status.php
    $maxRooms = null;
    try {
        $statusFile = __DIR__ . '/../temp/license_cache.json';
        
        // Si caché no existe, generarlo incluyendo license_status.php
        // (usuario ya está logueado, así que no hay problema de autenticación)
        if (!file_exists($statusFile)) {
            try {
                ob_start();
                // Suppressar header() calls y output
                @include __DIR__ . '/license_status.php';
                ob_end_clean();
            } catch (Exception $genEx) {
                @file_put_contents($logDir . 'license_error.log', date('Y-m-d H:i:s') . ' - Error generando caché: ' . $genEx->getMessage() . PHP_EOL, FILE_APPEND);
            }
        }
        
        // Ahora intentar leer el caché (ya debe existir)
        if (file_exists($statusFile)) {
            $cached = @json_decode(file_get_contents($statusFile), true);
            if ($cached && isset($cached['limits']['max_rooms'])) {
                $maxRooms = (int)$cached['limits']['max_rooms'];
            }
        }
    } catch (Exception $e) {
        @file_put_contents($logDir . 'license_error.log', date('Y-m-d H:i:s') . ' - Error leyendo caché: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
    }    
    // Obtener validaciÃ³n de licencia del servidor admin
    $config = Config::getInstance();
    $licenseKey = $config->get('license_key') ?: (defined('LICENSE_KEY') ? LICENSE_KEY : '');
    $licenseServer = defined('LICENSE_SERVER') ? LICENSE_SERVER : 'https://admin.casatruenas.com.ar/api/license.php';
    $licenseValidation = null;
    
    if (!empty($licenseKey)) {
        try {
            $ch = curl_init($licenseServer . '?action=validate&key=' . urlencode($licenseKey));
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false
            ]);
            $response = @curl_exec($ch);
            // curl_close() no es necesario en PHP 8.0+
            
            if ($response) {
                $licenseValidation = @json_decode($response, true);
            }
        } catch (Exception $e) {
            @file_put_contents($logDir . 'license_error.log', date('Y-m-d H:i:s') . ' - ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
        }
    }

    // Obtener configuraciÃ³n de OPERA desde base de datos
    $operaConfig = $config->getOperaConfig();

    if (!$operaConfig) {
        return json_encode([
            'success' => false,
            'error' => 'ConfiguraciÃ³n OPERA no encontrada'
        ], JSON_UNESCAPED_UNICODE);
    }

    // Construir XML Request
    function buildFetchHouseKeepingRoomStatusRequest($cfg) {
        $chain = htmlspecialchars($cfg['chain_code'], ENT_XML1);
        $hotel = htmlspecialchars($cfg['hotel_code'], ENT_XML1);
        
        $body = '<FetchHouseKeepingRoomStatusRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">';
        $body .= "<HotelReference chainCode=\"{$chain}\" hotelCode=\"{$hotel}\" />";
        $body .= '<Criteria/>';
        $body .= '</FetchHouseKeepingRoomStatusRequest>';
        
        return $body;
    }

    function sendOperaRequest($cfg, $bodyXml) {
        $endpoint = $cfg['endpoint'];
        
        // Para header wsa:To: convertir HTTPS → HTTP
        $endpointForWsaTo = $endpoint;
        if (strpos($endpointForWsaTo, 'https://') === 0) {
            $endpointForWsaTo = 'http://' . substr($endpointForWsaTo, 8);
        }
        
        // Para CURL: mantener endpoint tal cual (HTTPS)
        
        $soapAction = rtrim($cfg['soap_action_base'], '#') . '#FetchHouseKeepingRoomStatus';
        $messageId = "urn:uuid:" . guidv4();
        
        // OGHeader - IGUAL QUE EN test_opera.php QUE FUNCIONA
        $timestamp = gmdate("Y-m-d\TH:i:s\Z");  // UTC format
        $transactionID = guidv4();
        
        $ogHeader = <<<XML
<OGHeader xmlns="http://webservices.micros.com/og/4.3/Core/" 
    transactionID="{$transactionID}" 
    timeStamp="{$timestamp}" 
    primaryLangID="EN" 
    channelValidation="false" 
    terminalID="{$cfg['terminal_id']}">
    <Origin systemType="{$cfg['system_type']}" />
    <Destination systemType="{$cfg['destination_system']}" />
    <Authentication>
        <UserCredentials>
            <UserName>{$cfg['username']}</UserName>
            <UserPassword>{$cfg['password']}</UserPassword>
            <Domain>{$cfg['domain']}</Domain>
            <SecurityId>{$cfg['chain_code']}</SecurityId>
        </UserCredentials>
        <Licence><Key/></Licence>
    </Authentication>
</OGHeader>
XML;
        
        $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:wsa="http://schemas.xmlsoap.org/ws/2004/08/addressing">'
            . '<soap:Header>'
            . '<wsa:Action>' . htmlspecialchars($soapAction, ENT_XML1) . '</wsa:Action>'
            . '<wsa:MessageID>' . $messageId . '</wsa:MessageID>'
            . '<wsa:To>' . htmlspecialchars($endpointForWsaTo, ENT_XML1) . '</wsa:To>'
            . $ogHeader
            . '</soap:Header>'
            . '<soap:Body>'
            . $bodyXml
            . '</soap:Body>'
            . '</soap:Envelope>';
        
        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $envelope);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: text/xml; charset=utf-8",
            "SOAPAction: \"{$soapAction}\"",
            "Accept: text/xml"
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        // curl_close() no es necesario en PHP 8.0+
        
        return [
            'success' => ($response !== false && $httpCode === 200),
            'http_code' => $httpCode,
            'raw' => $response,
            'error' => $error
        ];
    }

    function guidv4() {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%02x%02x%02x%02x-%02x%02x-%02x%02x-%02x%02x-%02x%02x%02x%02x%02x%02x', str_split(bin2hex($data), 2));
    }

    function cleanXml(string $s) {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
        if (substr($s, 0, 3) === "\xEF\xBB\xBF") $s = substr($s, 3);
        return trim($s);
    }

    // Llamar OPERA
    $bodyXml = buildFetchHouseKeepingRoomStatusRequest($operaConfig);
    $resp = sendOperaRequest($operaConfig, $bodyXml);

    if (!$resp['success']) {
        return json_encode([
            'success' => false,
            'error' => 'Error al consultar OPERA: HTTP ' . $resp['http_code']
        ], JSON_UNESCAPED_UNICODE);
    }

    $raw = $resp['raw'];
    @file_put_contents($logDir . 'last_response.xml', $raw);

    libxml_use_internal_errors(true);
    $dom = new DOMDocument('1.0', 'UTF-8');
    $rawClean = cleanXml($raw);
    $loaded = @$dom->loadXML($rawClean);

    if (!$loaded) {
        $errs = libxml_get_errors();
        $errText = [];
        foreach ($errs as $e) $errText[] = trim($e->message);
        return json_encode([
            'success' => false,
            'error' => 'XML invÃ¡lido: ' . implode(', ', $errText)
        ], JSON_UNESCAPED_UNICODE);
    }

    $xp = new DOMXPath($dom);
    foreach ($dom->documentElement->attributes as $attr) {
        if (strpos($attr->nodeName, 'xmlns:') === 0) {
            $prefix = substr($attr->nodeName, 6);
            $xp->registerNamespace($prefix, $attr->nodeValue);
        } elseif ($attr->nodeName === 'xmlns') {
            $xp->registerNamespace('def', $attr->nodeValue);
        }
    }

    $getVal = function(DOMXPath $xp, DOMElement $node, array $names) {
        foreach ($names as $n) {
            if ($node->hasAttribute($n)) {
                $v = trim($node->getAttribute($n));
                if ($v !== '') return $v;
            }
            $val = $xp->evaluate("string(.//*[local-name()='{$n}'][1])", $node);
            if ($val !== null && trim($val) !== '') return trim($val);
        }
        return '';
    };

    $nodes = $xp->query("//*[local-name()='HKRoomStatus' or local-name()='HouseKeepingRoomStatus' or local-name()='RoomStatus' or local-name()='HKRoom']");

    $rooms = [];
    if ($nodes && $nodes->length > 0) {
        foreach ($nodes as $node) {
            if (!($node instanceof DOMElement)) continue;

            $roomNumber = $getVal($xp, $node, ['RoomNumber','Room','Number','Code']);
            if ($roomNumber === '') continue;

            $roomStatus = $getVal($xp, $node, ['RoomStatus','RoomStatusType','Status']);
            $housekeeping = $getVal($xp, $node, ['HouseKeepingStatus','HousekeepingStatus','HKStatus','Housekeeping']);
            $foStatus = $getVal($xp, $node, ['FrontOfficeStatus','FOStatus','FrontOffice','FO']);
            $roomType = $getVal($xp, $node, ['RoomType','Type','RoomTypeCode']);
            $roomClass = $getVal($xp, $node, ['RoomClass','Class']);
            $floor = $getVal($xp, $node, ['Floor','RoomFloor','FloorNumber']);
            $reservationStatus = $getVal($xp, $node, ['ReservationStatus','ResStatus','Reservation']);
            $dnd = $getVal($xp, $node, ['DND','DoNotDisturb','DoNotDisturbFlag']);
            $lastCheckOutDate = $getVal($xp, $node, ['LastCheckOutDate','CheckOutDate']);
            $nextReservationDate = $getVal($xp, $node, ['NextReservationDate','NextCheckInDate']);

            $rooms[$roomNumber] = [
                'roomNumber' => trim($roomNumber),
                'roomStatus' => strtoupper(trim($roomStatus)),
                'housekeeping' => strtoupper(trim($housekeeping)),
                'foStatus' => strtoupper(trim($foStatus)),
                'roomType' => trim($roomType),
                'roomClass' => trim($roomClass),
                'floor' => trim($floor),
                'reservationStatus' => trim($reservationStatus),
                'dnd' => ($dnd === 'true' || $dnd === '1' || strtoupper($dnd) === 'Y') ? 'Y' : '',
                'lastCheckOutDate' => trim($lastCheckOutDate),
                'nextReservationDate' => trim($nextReservationDate),
                'raw' => trim($dom->saveXML($node))
            ];
        }
    }

    if (empty($rooms)) {
        $candidates = $xp->query("//*[local-name()='RoomNumber' or local-name()='Room']/parent::*");
        if ($candidates && $candidates->length > 0) {
            foreach ($candidates as $node) {
                if (!($node instanceof DOMElement)) continue;
                $roomNumber = $getVal($xp, $node, ['RoomNumber','Room','Number','Code']);
                if ($roomNumber === '') continue;
                $rooms[$roomNumber] = [
                    'roomNumber' => $roomNumber,
                    'roomStatus' => $getVal($xp, $node, ['RoomStatus','Status']),
                    'housekeeping' => $getVal($xp, $node, ['HouseKeepingStatus','HousekeepingStatus']),
                    'foStatus' => $getVal($xp, $node, ['FOStatus','FrontOfficeStatus','FO']),
                    'roomType' => $getVal($xp, $node, ['RoomType','Type']),
                    'roomClass' => $getVal($xp, $node, ['RoomClass','Class']),
                    'floor' => $getVal($xp, $node, ['Floor','RoomFloor']),
                    'reservationStatus' => $getVal($xp, $node, ['ReservationStatus','ResStatus']),
                    'dnd' => '',
                    'lastCheckOutDate' => $getVal($xp, $node, ['LastCheckOutDate','CheckOutDate']),
                    'nextReservationDate' => $getVal($xp, $node, ['NextReservationDate','NextCheckInDate']),
                    'raw' => trim($dom->saveXML($node))
                ];
            }
        }
    }

    $outputRooms = array_values($rooms);

// ========== AGREGAR ORDENAMIENTO AQUÍ ==========
// Ordenar habitaciones numéricament por roomNumber
usort($outputRooms, function($a, $b) {
    $numA = (int)preg_replace('/[^\d]/', '', $a['roomNumber'] ?? 0);
    $numB = (int)preg_replace('/[^\d]/', '', $b['roomNumber'] ?? 0);
    return $numA <=> $numB;
});
// ================================================

    // Ordenar habitaciones por número antes de limitar
    usort($outputRooms, function($a, $b) {
        $numA = (int)preg_replace('/[^\d]/', '', $a['roomNumber'] ?? 0);
        $numB = (int)preg_replace('/[^\d]/', '', $b['roomNumber'] ?? 0);
        return $numA <=> $numB;
    });
    
    // Limitar habitaciones segÃºn max_rooms del cachÃ© de licencia
    $limitedRooms = $outputRooms;
    if ($maxRooms && count($outputRooms) > $maxRooms) {
        $limitedRooms = array_slice($outputRooms, 0, $maxRooms);
    }

    @file_put_contents($logDir . 'parse_debug.json', json_encode([
        'count' => count($limitedRooms),
        'timestamp' => date('Y-m-d H:i:s'),
        'sample' => array_slice($limitedRooms, 0, 8),
        'max_rooms' => $maxRooms
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    return json_encode([
        'success' => true,
        'rooms' => $limitedRooms
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    return json_encode([
        'success' => false,
        'error' => 'ExcepciÃ³n: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}








