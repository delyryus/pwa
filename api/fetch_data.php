<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header("Content-Type: application/json; charset=utf-8");

try {
    require_once __DIR__ . '/../includes/Config.php';
    require_once __DIR__ . '/../includes/Database.php';

    $logDir = __DIR__ . '/../logs/';
    if (!is_dir($logDir)) @mkdir($logDir, 0777, true);

    // Obtener configuración de OPERA desde base de datos
    $config = Config::getInstance();
    $operaConfig = $config->getOperaConfig();

    if (!$operaConfig) {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'error' => 'Configuración OPERA no encontrada en base de datos',
            'debug' => 'Verifica la tabla canales_opera'
        ], JSON_UNESCAPED_UNICODE);
        @file_put_contents($logDir . 'fetch_error.log', date('Y-m-d H:i:s') . ' - Configuración OPERA no encontrada' . PHP_EOL, FILE_APPEND);
        exit;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Error al cargar configuración: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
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

// Función para enviar SOAP
function sendOperaRequest($cfg, $bodyXml) {
    $logDir = __DIR__ . '/../logs/';
    if (!is_dir($logDir)) @mkdir($logDir, 0777, true);
    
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
    $transactionID = guidv4();
    $timestamp = gmdate("Y-m-d\TH:i:s\Z");  // UTC format
    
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
    
    // Envelope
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
    
    // Log detallado
    @file_put_contents($logDir . 'soap_request_debug.log', date('Y-m-d H:i:s') . " - ENDPOINT: " . $endpoint . "\n", FILE_APPEND);
    @file_put_contents($logDir . 'soap_request_debug.log', date('Y-m-d H:i:s') . " - WSA:TO: " . $endpointForWsaTo . "\n", FILE_APPEND);
    @file_put_contents($logDir . 'soap_request.xml', $envelope);
    
    // Enviar con CURL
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
    curl_setopt($ch, CURLOPT_VERBOSE, true);
    
    // Capturar verbose output
    $verboseLog = fopen('php://temp', 'w+');
    curl_setopt($ch, CURLOPT_STDERR, $verboseLog);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    $curlInfo = curl_getinfo($ch);
    
    // Guardar verbose log
    rewind($verboseLog);
    $verbose = stream_get_contents($verboseLog);
    fclose($verboseLog);
    
    @file_put_contents($logDir . 'soap_request_debug.log', date('Y-m-d H:i:s') . " - HTTP CODE: " . $httpCode . "\n", FILE_APPEND);
    @file_put_contents($logDir . 'soap_response.xml', $response);
    @file_put_contents($logDir . 'soap_curl_verbose.log', $verbose);
    
    if ($error) {
        @file_put_contents($logDir . 'soap_request_debug.log', date('Y-m-d H:i:s') . " - CURL ERROR: " . $error . "\n", FILE_APPEND);
    }
    
    if (empty($response)) {
        @file_put_contents($logDir . 'soap_request_debug.log', date('Y-m-d H:i:s') . " - WARNING: EMPTY RESPONSE\n", FILE_APPEND);
    }
    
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

// Llamar OPERA
try {
    $bodyXml = buildFetchHouseKeepingRoomStatusRequest($operaConfig);
    @file_put_contents($logDir . 'request_body.xml', $bodyXml);
    
    $resp = sendOperaRequest($operaConfig, $bodyXml);

    if (!$resp['success']) {
        @file_put_contents($logDir . 'last_response_fail.xml', $resp['raw'] ?? '');
        @file_put_contents($logDir . 'fetch_error.log', date('Y-m-d H:i:s') . ' - Error OPERA HTTP ' . $resp['http_code'] . ': ' . $resp['error'] . PHP_EOL, FILE_APPEND);
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Error al consultar OPERA',
            'http_code' => $resp['http_code'],
            'debug' => substr($resp['error'], 0, 500)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
} catch (Exception $e) {
    @file_put_contents($logDir . 'fetch_error.log', date('Y-m-d H:i:s') . ' - Excepción OPERA: ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Excepción al consultar OPERA: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = $resp['raw'];
@file_put_contents($logDir . 'last_response.xml', $raw);

// Limpiar y cargar DOM
function cleanXml(string $s) {
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
    if (substr($s, 0, 3) === "\xEF\xBB\xBF") $s = substr($s, 3);
    return trim($s);
}

$rawClean = cleanXml($raw);
libxml_use_internal_errors(true);
$dom = new DOMDocument('1.0', 'UTF-8');
$loaded = @$dom->loadXML($rawClean);

if (!$loaded) {
    $errs = libxml_get_errors();
    $errText = [];
    foreach ($errs as $e) $errText[] = trim($e->message);
    @file_put_contents($logDir . 'xml_error.log', date('Y-m-d H:i:s') . ' - ' . json_encode($errText) . PHP_EOL, FILE_APPEND);
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'XML inválido',
        'xml_errors' => $errText,
        'raw_sample' => substr($rawClean, 0, 300)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$xp = new DOMXPath($dom);

// Registrar namespaces
foreach ($dom->documentElement->attributes as $attr) {
    if (strpos($attr->nodeName, 'xmlns:') === 0) {
        $prefix = substr($attr->nodeName, 6);
        $xp->registerNamespace($prefix, $attr->nodeValue);
    } elseif ($attr->nodeName === 'xmlns') {
        $xp->registerNamespace('def', $attr->nodeValue);
    }
}

// Helper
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

// Buscar nodos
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

// Fallback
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

@file_put_contents($logDir . 'parse_debug.json', json_encode([
    'count' => count($outputRooms),
    'timestamp' => date('Y-m-d H:i:s'),
    'sample' => array_slice($outputRooms, 0, 8)
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

// Log de éxito
@file_put_contents($logDir . 'fetch_success.log', date('Y-m-d H:i:s') . ' - Datos obtenidos: ' . count($outputRooms) . ' habitaciones' . PHP_EOL, FILE_APPEND);

echo json_encode([
    'success' => true,
    'rooms' => $outputRooms
], JSON_UNESCAPED_UNICODE);