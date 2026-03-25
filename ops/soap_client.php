<?php
/**
 * ops/soap_client.php
 * Cliente SOAP 1.1 robusto con DOMDocument para OPERA OWS/HTNG
 * Soporta configuración desde archivo o parámetro (base de datos)
 */

require_once __DIR__ . '/soap_config_factory.php';

if (!function_exists('sendSoapRequestOpera')) {

/**
 * Enviar request SOAP 1.1 hacia OPERA OWS/HTNG
 * @param string $operationName Nombre de la operación SOAP
 * @param string|null $bodyXml Body XML del request
 * @param int $timeout Timeout en segundos
 * @param array|null $cfgParam Configuración (si es null, carga de config.php)
 */
function sendSoapRequestOpera($operationName, $bodyXml = null, $timeout = 30, $cfgParam = null)
{
    // ========================
    //  CARGAR CONFIGURACIÓN
    // ========================
    
    // Si se pasa configuración como parámetro, usarla
    if ($cfgParam !== null && is_array($cfgParam) && !empty($cfgParam['endpoint'])) {
        $cfg = $cfgParam;
    } else {
        // Fallback: cargar desde archivo config.php
        $cfgPath = __DIR__ . '/config.php';
        if (!file_exists($cfgPath)) {
            return array(
                'success' => false,
                'http_code' => 0,
                'error' => 'config.php no encontrado y no se proporcionó configuración',
                'debug' => ''
            );
        }
        $cfg = include $cfgPath;
    }

    if (!isset($cfg['endpoint']) || !isset($cfg['soap_action_base'])) {
        return array(
            'success' => false,
            'http_code' => 0,
            'error' => 'Configuración incompleta (endpoint o soap_action_base faltante)',
            'debug' => ''
        );
    }

    // **IMPORTANTE: DETECTAR Y GUARDAR PROTOCOLO - SIN FACTORY**
    // El factory puede causar problemas, mejor hacerlo simple
    $protocolType = isset($cfg['tipo_protocolo']) ? strtoupper(trim($cfg['tipo_protocolo'])) : 'OWS';
    
    // DEBUG LOG
    $logDir = isset($cfg['log_path']) ? rtrim($cfg['log_path'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR : __DIR__ . '/../logs/';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }
    
    // Log a archivo y a stdout
    $debugMsg = date('Y-m-d H:i:s') . " - Protocol detected: '" . $protocolType . "' (tipo_protocolo=" . ($cfg['tipo_protocolo'] ?? 'NOT SET') . ")";
    // error_log("[SOAP] " . $debugMsg);  // Comentado para evitar output en respuesta HTTP
    @file_put_contents($logDir . "protocol_debug.log", $debugMsg . "\n", FILE_APPEND);

    // Asegurar formato ...wsdl#
    $soapActionBase = $cfg['soap_action_base'];
    if (substr($soapActionBase, -1) !== '#') {
        $soapActionBase .= '#';
    }

    // ===============================
    //  GENERAR BODY SI NO LO PASAN
    // ===============================
    if ($bodyXml === null) {
        // Seleccionar builder basado en protocolo
        if ($protocolType === 'HTNG') {
            $builder = __DIR__ . '/build_reservation_lookup_request.php';
        } else {
            $builder = __DIR__ . '/build_fetch_housekeeping_room_status_xml.php';
        }
        
        if (file_exists($builder)) {
            require_once $builder;
            if ($protocolType === 'HTNG') {
                if (function_exists('buildReservationLookupRequest')) {
                    $bodyXml = buildReservationLookupRequest($cfg, array());
                }
            } else {
                if (function_exists('buildFetchHouseKeepingRoomStatusRequest')) {
                    $bodyXml = buildFetchHouseKeepingRoomStatusRequest($cfg, array());
                }
            }
        }
    }

    if ($bodyXml === null) {
        return array(
            'success' => false,
            'http_code' => 0,
            'error' => 'No se proporcionó body XML ni builder disponible.',
            'debug' => ''
        );
    }

    // ================
    //  LOGS
    // ================
    $logDir = isset($cfg['log_path']) ? rtrim($cfg['log_path'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR : __DIR__ . '/../logs/';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }

    // ===================
    // SOAPAction
    // ===================
    // Asegurar que soapActionBase termine en # para concatenar correctamente
    // Ej: base = "http://example.com/service#" + operationName = "ReservationLookup"
    // Result = "http://example.com/service#ReservationLookup"
    if (substr($soapActionBase, -1) !== '#') {
        $soapActionBase .= '#';
    }
    $soapActionFull = $soapActionBase . $operationName;
    $endpoint = $cfg['endpoint'];
    
    // Para header <wsa:To>: convertir HTTPS → HTTP
    $endpointForWsaTo = $endpoint;
    if (strpos($endpointForWsaTo, 'https://') === 0) {
        $endpointForWsaTo = 'http://' . substr($endpointForWsaTo, 8);
    }
    
    // Para CURL: convertir HTTP → HTTPS
    if (strpos($endpoint, 'http://') === 0) {
        $endpoint = 'https://' . substr($endpoint, 7);
    }
    
    $messageId = "urn:uuid:" . guidv4();

    // ==============================
    // CREAR ENVELOPE usando DOM
    // ==============================
    
    // DEBUG: Loggear decision
    @file_put_contents($logDir . "protocol_debug.log", date('Y-m-d H:i:s') . " - Checking protocol for envelope: protocolType='" . $protocolType . "' (=== 'HTNG'? " . ($protocolType === 'HTNG' ? 'YES' : 'NO') . ")\n", FILE_APPEND);
    
    if ($protocolType === 'HTNG') {
        // *** HTNG PROTOCOL ***
        @file_put_contents($logDir . "protocol_debug.log", date('Y-m-d H:i:s') . " - Building HTNG envelope\n", FILE_APPEND);
        $xml = buildHTNGSoapEnvelope($operationName, $bodyXml, $cfg, $messageId, $endpointForWsaTo, $soapActionFull);
    } else {
        // *** OWS PROTOCOL (DEFAULT) ***
        @file_put_contents($logDir . "protocol_debug.log", date('Y-m-d H:i:s') . " - Building OWS envelope (fallback)\n", FILE_APPEND);
        $ogHeader = buildOGHeaderXml_safe($cfg);
        
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soap:Envelope '
                . 'xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" '
                . 'xmlns:wsa="http://schemas.xmlsoap.org/ws/2004/08/addressing">'
            . '<soap:Header>'
                . '<wsa:Action>' . htmlspecialchars($soapActionFull, ENT_XML1) . '</wsa:Action>'
                . '<wsa:MessageID>' . $messageId . '</wsa:MessageID>'
                . '<wsa:To>' . htmlspecialchars($endpointForWsaTo, ENT_XML1) . '</wsa:To>'
                . $ogHeader
            . '</soap:Header>'
            . '<soap:Body>'
                . $bodyXml
            . '</soap:Body>'
            . '</soap:Envelope>';
    }

    // Validar DOM
    $dom = new DOMDocument("1.0", "UTF-8");
    $dom->preserveWhiteSpace = false;
    $dom->formatOutput = false;

    libxml_use_internal_errors(true);
    $ok = $dom->loadXML($xml);

    if (!$ok) {
        @file_put_contents($logDir . "dom_error.log", print_r(libxml_get_errors(), true));
        return array(
            "success" => false,
            "error" => "XML SOAP mal formado",
            "debug" => $xml,
            "http_code" => 0
        );
    }

    $envelope = $dom->saveXML();

    // Log request SIEMPRE (antes de intentar conexión)
    @file_put_contents($logDir . "last_request.xml", $envelope);
    @file_put_contents($logDir . "last_request_" . $operationName . ".xml", $envelope);

    // ========================
    //    EJECUTAR CURL
    // ========================
    $headers = array(
        "Content-Type: text/xml; charset=utf-8",
        "SOAPAction: \"{$soapActionFull}\"",
        "Accept: text/xml"
    );

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $envelope);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, max(50, intval($timeout)));

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    @curl_close($ch);  // Suppressed deprecated warning

    // Log response
    $responseLog = $response !== false ? $response : "CURL ERROR: " . $curlErr;
    @file_put_contents($logDir . "last_response.xml", $responseLog);
    @file_put_contents($logDir . "last_response_" . $operationName . ".xml", $responseLog);

    return array(
        "success" => ($response !== false && $http === 200),
        "http_code" => $http,
        "error" => $curlErr,
        "debug" => $response,
        "raw" => $response
    );
}


/**
 * Construye OGHeader limpio y válido
 */
function buildOGHeaderXml_safe($cfg)
{
    $transactionID = guidv4();
    
    // Usar zona horaria de México en lugar de UTC
    date_default_timezone_set('America/Mexico_City');
    $timestamp = date("Y-m-d\TH:i:s") . "-06:00";
    
    $terminalId = isset($cfg['terminal_id']) ? $cfg['terminal_id'] : 'WEB';
    $systemType = isset($cfg['system_type']) ? $cfg['system_type'] : 'WEB';
    $destSystem = isset($cfg['destination_system']) ? $cfg['destination_system'] : 'PMS';
    $username = isset($cfg['username']) ? $cfg['username'] : '';
    $password = isset($cfg['password']) ? $cfg['password'] : '';
    $domain = isset($cfg['domain']) ? $cfg['domain'] : '';
    $entityId = isset($cfg['entity_id']) ? $cfg['entity_id'] : '';

    return '<OGHeader xmlns="http://webservices.micros.com/og/4.3/Core/" 
    transactionID="' . $transactionID . '" 
    timeStamp="' . $timestamp . '" 
    primaryLangID="EN" 
    channelValidation="false" 
    terminalID="' . htmlspecialchars($terminalId, ENT_XML1) . '">
    <Origin systemType="' . htmlspecialchars($systemType, ENT_XML1) . '" />
    <Destination systemType="' . htmlspecialchars($destSystem, ENT_XML1) . '" />
    <Authentication>
        <UserCredentials>
            <UserName>' . htmlspecialchars($username, ENT_XML1) . '</UserName>
            <UserPassword>' . htmlspecialchars($password, ENT_XML1) . '</UserPassword>
            <Domain>' . htmlspecialchars($domain, ENT_XML1) . '</Domain>
            <SecurityId>' . htmlspecialchars($entityId, ENT_XML1) . '</SecurityId>
        </UserCredentials>
        <Licence>
            <Key/>
        </Licence>
    </Authentication>
</OGHeader>';
}


/**
 * GUID v4
 */
if (!function_exists('guidv4')) {
function guidv4()
{
    // Versión más robusta de GUID
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,  // Versión 4
        mt_rand(0, 0x3fff) | 0x8000,  // Variante 1
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}
}

/**
 * Construye SOAP Envelope para HTNG con WS-Security
 */
function buildHTNGSoapEnvelope($operationName, $bodyXml, $cfg, $messageId, $endpoint, $soapActionFull)
{
    $htngNamespace = isset($cfg['htng_namespace']) ? $cfg['htng_namespace'] : 'http://webservices.micros.com/htng/5.1/HouseKeeping.wsdl';
    
    // Username token para WS-Security
    $username = isset($cfg['username']) ? $cfg['username'] : '';
    $password = isset($cfg['password']) ? $cfg['password'] : '';
    
    // Timestamp WS-Security
    $timestamp = gmdate("Y-m-d\TH:i:s\Z");
    $nonce = base64_encode(openssl_random_pseudo_bytes(16));
    
    // WS-Security header (Username Token with PasswordText - NOT PasswordDigest)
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
    
    // Construir envelope HTNG
    // Para HTNG, el wsa:To debe ser la URI del actor del servicio, no el endpoint HTTP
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
    
    return $xml;
}

} // close if