<?php
/**
 * API para probar conexion OPERA
 */

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . '/../../includes/Auth.php';
require_once __DIR__ . '/../../includes/Database.php';
require_once __DIR__ . '/../../ops/soap_client.php';
require_once __DIR__ . '/../../ops/build_fetch_housekeeping_room_status_xml.php';
require_once __DIR__ . '/../../ops/build_reservation_lookup_request.php';

$auth = Auth::getInstance();

if (!$auth->isAuthenticated() || !$auth->isAdmin()) {
    http_response_code(403);
    echo json_encode(array('success' => false, 'error' => 'Sin permisos'));
    exit;
}

$db = Database::getInstance();

try {
    $cfg = null;
    
    // Si viene canal_id, cargar de DB
    if (isset($_GET['canal_id'])) {
        $canal = $db->fetchOne("SELECT * FROM canales_opera WHERE id = ?", array(intval($_GET['canal_id'])));
        
        if (!$canal) {
            echo json_encode(array('success' => false, 'error' => 'Canal no encontrado'));
            exit;
        }
        
        $cfg = array(
            'endpoint' => $canal['endpoint'],
            'soap_action_base' => $canal['soap_action_base'],
            'username' => $canal['username'],
            'password' => $canal['password'],
            'domain' => $canal['domain'],
            'chain_code' => $canal['chain_code'],
            'hotel_code' => $canal['hotel_code'],
            'terminal_id' => $canal['terminal_id'],
            'system_type' => $canal['system_type'],
            'destination_system' => $canal['destination_system'],
            'entity_id' => $canal['entity_id'],
            'tipo_protocolo' => $canal['tipo_protocolo'] ?? 'OWS',
            'htng_namespace' => $canal['htng_namespace'] ?? null,
            'htng_soap_action' => $canal['htng_soap_action'] ?? null,
            'log_path' => dirname(dirname(__DIR__)) . '/logs/'
        );
    }
    // Si viene POST, usar datos del formulario
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        
        $tipo_protocolo = isset($input['tipo_protocolo']) ? strtoupper(trim($input['tipo_protocolo'])) : 'OWS';
        
        $cfg = array(
            'endpoint' => $input['endpoint'],
            'soap_action_base' => $tipo_protocolo === 'HTNG' ? ($input['htng_soap_action'] ?? 'http://webservices.micros.com/htng/5.1/HouseKeeping.wsdl#') : 'http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl#',
            'username' => $input['username'],
            'password' => $input['password'],
            'domain' => $input['domain'],
            'chain_code' => $input['chain_code'],
            'hotel_code' => $input['hotel_code'],
            'terminal_id' => $input['terminal_id'] ?: 'CHAWEB',
            'system_type' => 'WEB',
            'destination_system' => 'PMS',
            'entity_id' => $input['entity_id'] ?: $input['chain_code'],
            'tipo_protocolo' => $tipo_protocolo,
            'htng_namespace' => isset($input['htng_namespace']) ? trim($input['htng_namespace']) : null,
            'htng_soap_action' => isset($input['htng_soap_action']) ? trim($input['htng_soap_action']) : null,
            'log_path' => dirname(dirname(__DIR__)) . '/logs/'
        );
    } else {
        echo json_encode(array('success' => false, 'error' => 'Parametros insuficientes'));
        exit;
    }
    
    // Generar body XML según protocolo
    $protocolType = isset($cfg['tipo_protocolo']) ? strtoupper(trim($cfg['tipo_protocolo'])) : 'OWS';
    
    if ($protocolType === 'HTNG') {
        $bodyXml = buildReservationLookupRequest($cfg, array());
        $operationName = 'ReservationLookup';
    } else {
        $bodyXml = buildFetchHouseKeepingRoomStatusRequest($cfg, array());
        $operationName = 'FetchHouseKeepingRoomStatus';
    }
    
    // Ejecutar request
    $result = sendSoapRequestOperaWithConfig($cfg, $operationName, $bodyXml);
    
    if (!$result['success']) {
        $errorMsg = $result['error'] ?: 'Error de conexión desconocido';
        
        // Detectar tipo de error
        if (strpos($errorMsg, 'timed out') !== false || strpos($errorMsg, 'timeout') !== false) {
            $errorMsg = 'Timeout: El servidor OPERA no responde. Verifica que el endpoint esté disponible: ' . $cfg['endpoint'];
        } elseif (strpos($errorMsg, 'Connection refused') !== false) {
            $errorMsg = 'Conexión rechazada. El servidor no está disponible: ' . $cfg['endpoint'];
        } elseif (strpos($errorMsg, 'Could not resolve host') !== false) {
            $errorMsg = 'No se puede resolver el host. Verifica la URL del endpoint: ' . $cfg['endpoint'];
        }
        
        echo json_encode(array(
            'success' => false, 
            'error' => $errorMsg,
            'http_code' => $result['http_code'],
            'endpoint' => $cfg['endpoint'],
            'protocol' => $protocolType
        ));
        exit;
    }
    
    // Contar habitaciones en respuesta
    $rooms = 0;
    if (!empty($result['raw'])) {
        $rooms = substr_count($result['raw'], '<HKRoomStatus') + substr_count($result['raw'], '<RoomStatus');
    }
    
    echo json_encode(array('success' => true, 'rooms' => $rooms, 'message' => 'Conexion exitosa'));
    
} catch (Exception $e) {
    echo json_encode(array('success' => false, 'error' => $e->getMessage()));
}

/**
 * Version de sendSoapRequestOpera que acepta config externo y soporta HTNG
 */
function sendSoapRequestOperaWithConfig(array $cfg, string $operationName, string $bodyXml): array
{
    if (!str_ends_with($cfg['soap_action_base'], '#')) {
        $cfg['soap_action_base'] .= '#';
    }

    $logDir = rtrim($cfg['log_path'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }

    $soapActionFull = $cfg['soap_action_base'] . $operationName;
    $endpoint = $cfg['endpoint'];
    
    // CORRECCIÓN: Para el header <wsa:To>, convertir HTTPS a HTTP
    // Pero CURL sigue usando HTTPS para la conexión real
    $endpointForWsaTo = $endpoint;
    if (strpos($endpointForWsaTo, 'https://') === 0) {
        $endpointForWsaTo = 'http://' . substr($endpointForWsaTo, 8);
    }
    
    $messageId = "urn:uuid:" . guidv4();
    $timestamp = gmdate("Y-m-d\TH:i:s\Z");
    
    $protocolType = isset($cfg['tipo_protocolo']) ? strtoupper(trim($cfg['tipo_protocolo'])) : 'OWS';
    
    // Construir envelope según protocolo
    if ($protocolType === 'HTNG') {
        // HTNG con WS-Security
        // Generar nonce seguro: 16 bytes aleatorios en base64
        $nonce = base64_encode(bin2hex(pack('N4', mt_rand(), mt_rand(), mt_rand(), mt_rand())));
        $username = isset($cfg['username']) ? $cfg['username'] : '';
        $password = isset($cfg['password']) ? $cfg['password'] : '';
        
        $wsSecurityHeader = '
    <wsse:Security xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd" 
                   xmlns:wsu="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd"
                   soap:mustUnderstand="1">
        <wsu:Timestamp wsu:Id="Timestamp-' . guidv4() . '">
            <wsu:Created>' . $timestamp . '</wsu:Created>
            <wsu:Expires>' . gmdate("Y-m-d\TH:i:s\Z", time() + 3600) . '</wsu:Expires>
        </wsu:Timestamp>
        <wsse:UsernameToken wsu:Id="SecurityToken-' . guidv4() . '">
            <wsse:Username>' . htmlspecialchars($username, ENT_XML1) . '</wsse:Username>
            <wsse:Password Type="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordText">' . htmlspecialchars($password, ENT_XML1) . '</wsse:Password>
            <wsse:Nonce>' . $nonce . '</wsse:Nonce>
            <wsu:Created>' . $timestamp . '</wsu:Created>
        </wsse:UsernameToken>
    </wsse:Security>';
        
        $htngActorUri = 'http://www.micros.com/HTNGActivity/';
        
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soap:Envelope '
                . 'xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" '
                . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" '
                . 'xmlns:xsd="http://www.w3.org/2001/XMLSchema" '
                . 'xmlns:wsa="http://schemas.xmlsoap.org/ws/2004/08/addressing" '
                . 'xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd" '
                . 'xmlns:wsu="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-utility-1.0.xsd">'
            . '<soap:Header>'
                . '<wsa:Action>' . htmlspecialchars($soapActionFull, ENT_XML1) . '</wsa:Action>'
                . '<wsa:From><wsa:Address>urn:HOTSOS</wsa:Address></wsa:From>'
                . '<wsa:MessageID>' . $messageId . '</wsa:MessageID>'
                . '<wsa:ReplyTo><wsa:Address>http://schemas.xmlsoap.org/ws/2004/08/addressing/role/anonymous</wsa:Address></wsa:ReplyTo>'
                . '<wsa:To>' . htmlspecialchars($htngActorUri, ENT_XML1) . '</wsa:To>'
                . '<wsa:FaultTo><wsa:Address>http://schemas.xmlsoap.org/ws/2004/08/addressing/role/anonymous</wsa:Address></wsa:FaultTo>'
                . $wsSecurityHeader
            . '</soap:Header>'
            . '<soap:Body>'
                . $bodyXml
            . '</soap:Body>'
            . '</soap:Envelope>';
    } else {
        // OWS con OGHeader
        $transactionID = guidv4();
        
        $ogHeader = '<OGHeader xmlns="http://webservices.micros.com/og/4.3/Core/" 
        transactionID="' . $transactionID . '" 
        timeStamp="' . $timestamp . '" 
        primaryLangID="EN" 
        channelValidation="false" 
        terminalID="' . htmlspecialchars($cfg['terminal_id']) . '">
        <Origin systemType="' . htmlspecialchars($cfg['system_type']) . '" />
        <Destination systemType="' . htmlspecialchars($cfg['destination_system']) . '" />
        <Authentication>
            <UserCredentials>
                <UserName>' . htmlspecialchars($cfg['username']) . '</UserName>
                <UserPassword>' . htmlspecialchars($cfg['password']) . '</UserPassword>
                <Domain>' . htmlspecialchars($cfg['domain']) . '</Domain>
                <SecurityId>' . htmlspecialchars($cfg['entity_id'] ?: $cfg['chain_code']) . '</SecurityId>
            </UserCredentials>
            <Licence><Key/></Licence>
        </Authentication>
    </OGHeader>';

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:wsa="http://schemas.xmlsoap.org/ws/2004/08/addressing">'
            . '<soap:Header>'
            . '<wsa:Action>' . htmlspecialchars($soapActionFull) . '</wsa:Action>'
            . '<wsa:MessageID>' . $messageId . '</wsa:MessageID>'
            . '<wsa:To>' . htmlspecialchars($endpointForWsaTo) . '</wsa:To>'
            . $ogHeader
            . '</soap:Header>'
            . '<soap:Body>' . $bodyXml . '</soap:Body>'
            . '</soap:Envelope>';
    }

    @file_put_contents($logDir . "test_request.xml", $xml);

    $headers = array(
        "Content-Type: text/xml; charset=utf-8",
        "SOAPAction: \"{$soapActionFull}\"",
        "Accept: text/xml"
    );

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $xml);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 50);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    // curl_close() no es necesario en PHP 8.0+

    @file_put_contents($logDir . "test_response.xml", $response ?: "");
    
    return array(
        'success' => ($response !== false && intval($http) === 200),
        'http_code' => intval($http),
        'error' => $curlErr,
        'raw' => $response
    );
}

/**
 * GUID v4 mejorado
 */
if (!function_exists('guidv4')) {
function guidv4()
{
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}
}
?>