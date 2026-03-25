<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/Auth.php';
require_once __DIR__ . '/../includes/Config.php';

$auth = Auth::getInstance();
if (!$auth->isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'No autenticado']);
    exit;
}

$roomNumber = $_GET['room'] ?? '';

if (!$roomNumber) {
    echo json_encode(['success' => false, 'error' => 'Número de habitación requerido']);
    exit;
}

$config = Config::getInstance();
$operaConfig = $config->getOperaConfig();

if (!$operaConfig) {
    echo json_encode(['success' => false, 'error' => 'Configuración OPERA no disponible']);
    exit;
}

$reservationData = getReservationFromHK($operaConfig, $roomNumber);

echo json_encode([
    'success' => true,
    'room' => ['roomNumber' => $roomNumber],
    'guest' => $reservationData['guest'] ?? null,
    'reservation' => $reservationData['reservation'] ?? null
]);

function getReservationFromHK($cfg, $roomNumber) {
    $endpoint = $cfg['endpoint'];
    $soapAction = rtrim($cfg['soap_action_base'], '#') . '#FetchHouseKeepingRoomStatus';
    
    $chain = htmlspecialchars($cfg['chain_code'], ENT_XML1);
    $hotel = htmlspecialchars($cfg['hotel_code'], ENT_XML1);
    $room = htmlspecialchars($roomNumber, ENT_XML1);
    
    $bodyXml = <<<XML
<FetchHouseKeepingRoomStatusRequest xmlns="http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl">
    <HotelReference chainCode="{$chain}" hotelCode="{$hotel}" />
    <Criteria>
        <RoomNumberList xmlns="http://webservices.micros.com/og/4.3/HouseKeeping/">
            <Code xmlns="http://webservices.micros.com/og/4.3/Common/">{$room}</Code>
        </RoomNumberList>
    </Criteria>
</FetchHouseKeepingRoomStatusRequest>
XML;
    
    $transactionID = guidv4();
    
    // Usar zona horaria de México en lugar de UTC
    date_default_timezone_set('America/Mexico_City');
    $timestamp = date("Y-m-d\TH:i:s") . "-06:00";
    
    $messageId = "urn:uuid:" . guidv4();
    
    $ogHeader = <<<XML
<OGHeader xmlns="http://webservices.micros.com/og/4.3/Core/" 
    transactionID="{$transactionID}" 
    timeStamp="{$timestamp}" 
    primaryLangID="EN" 
    terminalID="{$cfg['terminal_id']}">
    <Origin systemType="{$cfg['system_type']}" />
    <Destination systemType="{$cfg['destination_system']}" />
    <Authentication>
        <UserCredentials>
            <UserName>{$cfg['username']}</UserName>
            <UserPassword>{$cfg['password']}</UserPassword>
            <Domain>{$cfg['domain']}</Domain>
        </UserCredentials>
    </Authentication>
</OGHeader>
XML;
    
    $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:wsa="http://schemas.xmlsoap.org/ws/2004/08/addressing">'
        . '<soap:Header>'
        . '<wsa:Action>' . htmlspecialchars($soapAction, ENT_XML1) . '</wsa:Action>'
        . '<wsa:MessageID>' . $messageId . '</wsa:MessageID>'
        . '<wsa:To>' . htmlspecialchars($endpoint, ENT_XML1) . '</wsa:To>'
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
    curl_close($ch);
    
    $logDir = dirname(__DIR__) . '/logs/';
    file_put_contents($logDir . 'room_detail_response.xml', $response);
    
    if ($response === false || $httpCode !== 200) {
        return ['guest' => null, 'reservation' => null];
    }
    
    return parseHKResponse($response, $roomNumber);
}

function parseHKResponse($xmlString, $roomNumber) {
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    if (!@$dom->loadXML($xmlString)) {
        return ['guest' => null, 'reservation' => null];
    }
    
    $xp = new DOMXPath($dom);
    
    $getVal = function($node, $names) use ($xp) {
        foreach ((array)$names as $n) {
            if ($node->hasAttribute($n)) {
                $v = trim($node->getAttribute($n));
                if ($v !== '') return $v;
            }
            $val = $xp->evaluate("string(.//*[local-name()='{$n}'][1])", $node);
            if ($val !== null && trim($val) !== '') return trim($val);
        }
        return '';
    };
    
    $guest = null;
    $reservation = null;
    
    // Buscar TODAS las habitaciones
    $roomNodes = $xp->query("//*[local-name()='HKRoomStatus']");
    
    // Filtrar para encontrar la habitación específica
    $targetNode = null;
    foreach ($roomNodes as $node) {
        $rn = $getVal($node, ['RoomNumber']);
        if ($rn === $roomNumber) {
            $targetNode = $node;
            break;
        }
    }
    
    if ($targetNode) {
        $resStatus = $getVal($targetNode, ['ReservationStatus']);
        $nextRes = $getVal($targetNode, ['NextReservationDate']);
        $lastCheckOut = $getVal($targetNode, ['LastCheckOutDate']);
        
        // Si hay reserva activa
        if ($resStatus && !in_array(strtoupper($resStatus), ['NOT RESERVED', 'DEPARTED'])) {
            $reservation = [
                'status' => $resStatus,
                'nextReservation' => $nextRes,
                'lastCheckOut' => $lastCheckOut,
                'arrivalDate' => null, // No disponible en HK
                'departureDate' => $nextRes // Usar NextReservationDate como aproximación
            ];
        } else if ($resStatus === 'DEPARTED') {
            $reservation = [
                'status' => $resStatus,
                'lastCheckOut' => $lastCheckOut,
                'nextReservation' => $nextRes
            ];
        }
    }
    
    return ['guest' => $guest, 'reservation' => $reservation];
}

function guidv4() {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%02x%02x%02x%02x-%02x%02x-%02x%02x-%02x%02x-%02x%02x%02x%02x%02x%02x', str_split(bin2hex($data), 2));
}