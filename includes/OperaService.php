<?php
/**
 * OperaService.php - Servicio centralizado para comunicación con OPERA PMS
 * Compatible con OPERA Web Services (OWS) 5.1
 * 
 * Estados OPERA soportados:
 * - DI = Dirty (Sucia)
 * - CL = Clean (Limpia) 
 * - IP = Inspected (Inspeccionada/Supervisada)
 * - OOO = Out of Order/Service (Fuera de servicio)
 * - PU = Pickup (En progreso)
 */

class OperaService {
    
    private $config;
    private $logFile;
    private $enabled = false;
    
    // Namespaces OWS
    const NS_HOUSEKEEPING_WSDL = 'http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl';
    const NS_HOUSEKEEPING = 'http://webservices.micros.com/og/4.3/HouseKeeping/';
    const NS_COMMON = 'http://webservices.micros.com/og/4.3/Common/';
    
    // Mapeo de estados internos a estados OPERA
    const STATUS_MAP = [
        'dirty' => 'DI',
        'clean' => 'CL', 
        'inspected' => 'IP',
        'pickup' => 'PU',
        'out_of_order' => 'OOO',
        // Aliases en español
        'sucia' => 'DI',
        'limpia' => 'CL',
        'supervisada' => 'IP',
        'en_progreso' => 'PU',
        'fuera_servicio' => 'OOO'
    ];
    
    public function __construct($config = null) {
        $this->logFile = dirname(__DIR__) . '/logs/opera_service.log';
        
        if ($config) {
            $this->config = $config;
            $this->enabled = true;
        } else {
            $this->loadConfig();
        }
    }
    
    /**
     * Carga la configuración de OPERA desde Config
     */
    private function loadConfig() {
        try {
            if (!class_exists('Config')) {
                require_once __DIR__ . '/Config.php';
            }
            $configInstance = Config::getInstance();
            $this->config = $configInstance->getOperaConfig();
            $this->enabled = !empty($this->config);
        } catch (Exception $e) {
            $this->log("Error cargando config: " . $e->getMessage(), 'ERROR');
            $this->enabled = false;
        }
    }
    
    /**
     * Verifica si el servicio está habilitado
     */
    public function isEnabled() {
        return $this->enabled && !empty($this->config);
    }
    
    /**
     * Obtiene la configuración actual
     */
    public function getConfig() {
        return $this->config;
    }
    
    /**
     * Actualiza el estado HK de una habitación en OPERA
     * 
     * @param string $roomNumber Número de habitación
     * @param string $status Estado a enviar (DI, CL, IP, OOO, PU o alias)
     * @return array ['success' => bool, 'message' => string, 'response' => string|null]
     */
    public function updateRoomStatus($roomNumber, $status) {
        if (!$this->isEnabled()) {
            $this->log("Servicio no habilitado - Room: $roomNumber, Status: $status", 'WARN');
            return [
                'success' => false,
                'message' => 'Servicio OPERA no configurado',
                'response' => null
            ];
        }
        
        // Normalizar el estado
        $operaStatus = $this->normalizeStatus($status);
        if (!$operaStatus) {
            $this->log("Estado no válido: $status", 'ERROR');
            return [
                'success' => false,
                'message' => "Estado no válido: $status",
                'response' => null
            ];
        }
        
        $this->log("Actualizando Room: $roomNumber -> HKStatus: $operaStatus", 'INFO');
        
        // Construir y enviar request SOAP
        $result = $this->sendUpdateHKStatusRequest($roomNumber, $operaStatus);
        
        $this->log("Resultado: " . ($result['success'] ? 'SUCCESS' : 'FAIL') . " - " . $result['message'], 
            $result['success'] ? 'INFO' : 'ERROR');
        
        return $result;
    }
    
    /**
     * Marca una habitación como LIMPIA (CL) - Usado cuando camarista finaliza
     */
    public function markAsClean($roomNumber) {
        return $this->updateRoomStatus($roomNumber, 'CL');
    }
    
    /**
     * Marca una habitación como INSPECCIONADA (IP) - Usado cuando supervisor aprueba
     */
    public function markAsInspected($roomNumber) {
        return $this->updateRoomStatus($roomNumber, 'IP');
    }
    
    /**
     * Marca una habitación como SUCIA (DI) - Usado cuando supervisor rechaza
     */
    public function markAsDirty($roomNumber) {
        return $this->updateRoomStatus($roomNumber, 'DI');
    }
    
    /**
     * Marca una habitación como EN PROGRESO/PICKUP (PU)
     */
    public function markAsPickup($roomNumber) {
        return $this->updateRoomStatus($roomNumber, 'PU');
    }
    
    /**
     * Marca una habitación como FUERA DE SERVICIO (OOO)
     */
    public function markAsOutOfOrder($roomNumber) {
        return $this->updateRoomStatus($roomNumber, 'OOO');
    }
    
    /**
     * Normaliza el estado a código OPERA
     */
    private function normalizeStatus($status) {
        $status = strtolower(trim($status));
        
        // Si ya es un código OPERA válido
        $validCodes = ['DI', 'CL', 'IP', 'OOO', 'PU', 'OC', 'VC', 'VD'];
        if (in_array(strtoupper($status), $validCodes)) {
            return strtoupper($status);
        }
        
        // Buscar en el mapeo
        if (isset(self::STATUS_MAP[$status])) {
            return self::STATUS_MAP[$status];
        }
        
        return null;
    }
    
    /**
     * Envía UpdateHouseKeepingRoomStatusRequest a OPERA
     */
    private function sendUpdateHKStatusRequest($roomNumber, $hkStatus) {
        $endpoint = $this->config['endpoint'] ?? '';
        $soapActionBase = $this->config['soap_action_base'] ?? '';
        $timeout = intval($this->config['soap_timeout'] ?? 15);
        
        if (empty($endpoint)) {
            return [
                'success' => false,
                'message' => 'Endpoint no configurado',
                'response' => null
            ];
        }
        
        // Construir el body XML
        $bodyXml = $this->buildUpdateHKStatusBody($roomNumber, $hkStatus);
        
        // Construir el envelope SOAP completo
        $soapXml = $this->buildSoapEnvelope($bodyXml);
        
        // SOAPAction para UpdateHouseKeepingRoomStatus
        $soapAction = rtrim($soapActionBase, '/#') . '#UpdateHouseKeepingRoomStatus';
        
        $this->log("Endpoint: $endpoint", 'DEBUG');
        $this->log("SOAPAction: $soapAction", 'DEBUG');
        $this->log("Request XML:\n$soapXml", 'DEBUG');
        
        // Enviar request
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $soapXml,
            CURLOPT_HTTPHEADER => [
                'Content-Type: text/xml; charset=utf-8',
                'SOAPAction: "' . $soapAction . '"',
                'Content-Length: ' . strlen($soapXml)
            ],
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        $this->log("Response HTTP: $httpCode", 'DEBUG');
        if ($response) {
            $this->log("Response Body:\n" . substr($response, 0, 2000), 'DEBUG');
        }
        
        if ($curlError) {
            return [
                'success' => false,
                'message' => "Error CURL: $curlError",
                'response' => null
            ];
        }
        
        // Analizar respuesta
        return $this->parseResponse($response, $httpCode);
    }
    
    /**
     * Construye el body XML para UpdateHouseKeepingRoomStatusRequest
     * Formato OWS 5.1 correcto
     */
    private function buildUpdateHKStatusBody($roomNumber, $hkStatus) {
        $chain = htmlspecialchars($this->config['chain_code'] ?? '', ENT_XML1);
        $hotel = htmlspecialchars($this->config['hotel_code'] ?? '', ENT_XML1);
        $room = htmlspecialchars($roomNumber, ENT_XML1);
        
        // Mapear códigos cortos a nombres completos que espera OPERA
        $statusMap = [
            'DI' => 'DIRTY',
            'CL' => 'CLEAN',
            'IP' => 'INSPECTED',
            'PU' => 'PICKUP',
            'OOO' => 'OUT_OF_ORDER',
            'OOS' => 'OUT_OF_SERVICE'
        ];
        
        $statusFull = $statusMap[strtoupper($hkStatus)] ?? strtoupper($hkStatus);
        
        $body = '<UpdateHouseKeepingRoomStatusRequest xmlns="' . self::NS_HOUSEKEEPING_WSDL . '">';
        $body .= '<HotelReference chainCode="' . $chain . '" hotelCode="' . $hotel . '" />';
        $body .= '<Criteria>';
        $body .= '<HouseKeepingStatus xmlns="' . self::NS_HOUSEKEEPING . '">';
        $body .= '<HouseKeepingStatus>';
        $body .= '<RoomNo>' . $room . '</RoomNo>';
        $body .= '<RoomStatus>' . $statusFull . '</RoomStatus>';
        $body .= '</HouseKeepingStatus>';
        $body .= '</HouseKeepingStatus>';
        $body .= '</Criteria>';
        $body .= '</UpdateHouseKeepingRoomStatusRequest>';
        
        return $body;
    }
    
    /**
     * Construye el envelope SOAP con autenticación OGHeader
     * Formato correcto para OPERA OWS 5.1
     */
    private function buildSoapEnvelope($bodyContent) {
        $username = $this->config['username'] ?? '';
        $password = $this->config['password'] ?? '';
        $domain = $this->config['domain'] ?? $this->config['hotel_code'] ?? '';
        $endpoint = $this->config['endpoint'] ?? '';
        $terminalId = $this->config['terminal_id'] ?? 'WEB';
        $systemType = $this->config['system_type'] ?? 'WEB';
        $destinationSystem = $this->config['destination_system'] ?? 'PMS';
        
        // Para header <wsa:To>: convertir HTTPS → HTTP (requerido por OPERA WSE)
        $endpointForWsaTo = $endpoint;
        if (strpos($endpointForWsaTo, 'https://') === 0) {
            $endpointForWsaTo = 'http://' . substr($endpointForWsaTo, 8);
        }
        
        // Generar IDs únicos
        $messageId = 'urn:uuid:' . $this->generateUuid();
        $transactionId = $this->generateTransactionId();
        $timestamp = gmdate('Y-m-d\TH:i:s\Z');
        
        // Namespaces
        $envelope = '<?xml version="1.0" encoding="UTF-8"?>';
        $envelope .= '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/" xmlns:wsa="http://schemas.xmlsoap.org/ws/2004/08/addressing">';
        
        // Header
        $envelope .= '<soap:Header>';
        
        // WS-Addressing
        $envelope .= '<wsa:Action>http://webservices.micros.com/ows/5.1/HouseKeeping.wsdl#UpdateHouseKeepingRoomStatus</wsa:Action>';
        $envelope .= '<wsa:MessageID>' . $messageId . '</wsa:MessageID>';
        $envelope .= '<wsa:To>' . htmlspecialchars($endpointForWsaTo, ENT_XML1) . '</wsa:To>';
        
        // OGHeader con Authentication
        $envelope .= '<OGHeader xmlns="http://webservices.micros.com/og/4.3/Core/" ';
        $envelope .= 'transactionID="' . $transactionId . '" ';
        $envelope .= 'timeStamp="' . $timestamp . '" ';
        $envelope .= 'primaryLangID="EN" ';
        $envelope .= 'terminalID="' . htmlspecialchars($terminalId, ENT_XML1) . '">';
        $envelope .= '<Origin systemType="' . htmlspecialchars($systemType, ENT_XML1) . '" />';
        $envelope .= '<Destination systemType="' . htmlspecialchars($destinationSystem, ENT_XML1) . '" />';
        
        // Authentication con UserCredentials
        if ($username && $password) {
            $envelope .= '<Authentication>';
            $envelope .= '<UserCredentials>';
            $envelope .= '<UserName>' . htmlspecialchars($username, ENT_XML1) . '</UserName>';
            $envelope .= '<UserPassword>' . htmlspecialchars($password, ENT_XML1) . '</UserPassword>';
            $envelope .= '<Domain>' . htmlspecialchars($domain, ENT_XML1) . '</Domain>';
            $envelope .= '</UserCredentials>';
            $envelope .= '</Authentication>';
        }
        
        $envelope .= '</OGHeader>';
        $envelope .= '</soap:Header>';
        
        // Body
        $envelope .= '<soap:Body>' . $bodyContent . '</soap:Body>';
        $envelope .= '</soap:Envelope>';
        
        return $envelope;
    }
    
    /**
     * Genera un UUID v4
     */
    private function generateUuid() {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
    
    /**
     * Genera un Transaction ID en formato OPERA
     */
    private function generateTransactionId() {
        $data = random_bytes(16);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
    
    // Métodos de seguridad legacy (mantener por compatibilidad)
    private function buildSecurityHeaderText($username, $password) {
        return ''; // No usado con OGHeader Authentication
    }
    
    private function buildSecurityHeaderDigest($username, $password) {
        return ''; // No usado con OGHeader Authentication
    }
    
    /**
     * Parsea la respuesta SOAP de OPERA
     */
    private function parseResponse($response, $httpCode) {
        if (empty($response)) {
            return [
                'success' => $httpCode >= 200 && $httpCode < 300,
                'message' => $httpCode >= 200 && $httpCode < 300 ? 'OK (sin body)' : "HTTP Error: $httpCode",
                'response' => null
            ];
        }
        
        // Buscar Result en la respuesta
        $success = false;
        $message = '';
        
        // Buscar resultStatusFlag="SUCCESS" o similar
        if (preg_match('/resultStatusFlag=["\'](\w+)["\']/', $response, $matches)) {
            $resultFlag = strtoupper($matches[1]);
            $success = in_array($resultFlag, ['SUCCESS', 'OK', 'TRUE']);
            $message = "Result: $resultFlag";
        }
        
        // Buscar errores en Fault
        if (preg_match('/<faultstring[^>]*>([^<]+)<\/faultstring>/i', $response, $matches)) {
            $success = false;
            $message = "SOAP Fault: " . $matches[1];
        }
        
        // Buscar errores en Text o Error
        if (!$success && preg_match('/<(?:Text|Error)[^>]*>([^<]+)<\/(?:Text|Error)>/i', $response, $matches)) {
            $message = $matches[1];
        }
        
        // Si no encontramos indicadores, basarnos en HTTP code
        if (empty($message)) {
            $success = $httpCode >= 200 && $httpCode < 300;
            $message = $success ? 'Estado actualizado' : "HTTP Error: $httpCode";
        }
        
        return [
            'success' => $success,
            'message' => $message,
            'response' => $response
        ];
    }
    
    /**
     * Obtiene el estado actual de una habitación desde OPERA
     */
    public function fetchRoomStatus($roomNumber = null, $params = []) {
        if (!$this->isEnabled()) {
            return ['success' => false, 'message' => 'Servicio no configurado', 'rooms' => []];
        }
        
        // Cargar builder si existe
        $builderFile = dirname(__DIR__) . '/includes/build_fetch_housekeeping_room_status_xml.php';
        if (!file_exists($builderFile)) {
            $builderFile = __DIR__ . '/build_fetch_housekeeping_room_status_xml.php';
        }
        
        if (file_exists($builderFile)) {
            require_once $builderFile;
        } else {
            return ['success' => false, 'message' => 'Builder de fetch no encontrado', 'rooms' => []];
        }
        
        // Si se especifica habitación, agregarla a los parámetros
        if ($roomNumber) {
            $params['RoomNumberList'] = [$roomNumber];
        }
        
        $bodyXml = buildFetchHouseKeepingRoomStatusRequest($this->config, $params);
        $soapXml = $this->buildSoapEnvelope($bodyXml);
        
        $soapAction = rtrim($this->config['soap_action_base'] ?? '', '/#') . '#FetchHouseKeepingRoomStatus';
        
        $this->log("FetchRoomStatus - SOAPAction: $soapAction", 'DEBUG');
        
        $ch = curl_init($this->config['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $soapXml,
            CURLOPT_HTTPHEADER => [
                'Content-Type: text/xml; charset=utf-8',
                'SOAPAction: "' . $soapAction . '"'
            ],
            CURLOPT_TIMEOUT => intval($this->config['soap_timeout'] ?? 30),
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        if ($curlError) {
            return ['success' => false, 'message' => "CURL Error: $curlError", 'rooms' => []];
        }
        
        // Parsear respuesta (simplificado)
        $rooms = [];
        if (preg_match_all('/<RoomNumber>([^<]+)<\/RoomNumber>.*?<HKStatus>([^<]+)<\/HKStatus>/s', $response, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $rooms[$m[1]] = $m[2];
            }
        }
        
        return [
            'success' => $httpCode >= 200 && $httpCode < 300,
            'message' => count($rooms) . ' habitaciones obtenidas',
            'rooms' => $rooms,
            'response' => $response
        ];
    }
    
    /**
     * Log de operaciones
     */
    private function log($message, $level = 'INFO') {
        $logDir = dirname($this->logFile);
        
        // Intentar crear directorio si no existe
        if (!is_dir($logDir)) {
            $created = @mkdir($logDir, 0755, true);
            if (!$created) {
                // Si no se puede crear, intentar en el directorio actual
                $this->logFile = __DIR__ . '/opera_service.log';
                $logDir = __DIR__;
            }
        }
        
        // Verificar si podemos escribir
        if (!is_writable($logDir)) {
            // Intentar en temp del sistema
            $this->logFile = sys_get_temp_dir() . '/opera_service.log';
        }
        
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[$timestamp] [$level] $message\n";
        
        $result = @file_put_contents($this->logFile, $logEntry, FILE_APPEND | LOCK_EX);
        
        // Si falla, escribir en error_log de PHP
        if ($result === false) {
            error_log("[OperaService] [$level] $message");
        }
    }
    
    /**
     * Obtiene la ruta actual del archivo de log
     */
    public function getLogPath() {
        return $this->logFile;
    }
    
    /**
     * Obtiene los últimos logs
     */
    public function getRecentLogs($lines = 50) {
        if (!file_exists($this->logFile)) {
            return [];
        }
        
        $allLines = file($this->logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        return array_slice($allLines, -$lines);
    }
    
    /**
     * Test de conexión con OPERA
     */
    public function testConnection() {
        if (!$this->isEnabled()) {
            return [
                'success' => false,
                'message' => 'Servicio no configurado'
            ];
        }
        
        $endpoint = $this->config['endpoint'] ?? '';
        
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false
        ]);
        
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            return [
                'success' => false,
                'message' => "Error de conexión: $error"
            ];
        }
        
        return [
            'success' => $httpCode > 0,
            'message' => $httpCode > 0 ? "Conexión OK (HTTP $httpCode)" : "Sin respuesta del servidor"
        ];
    }
}